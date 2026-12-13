<?php

declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

final class StreamController
{
    private PDO $db;
    private int $userId;
    private int $lastMessageId;
    private int $lastHeartbeat = 0;

    private array $config;

    public function __construct()
    {
        $this->config = require dirname(__DIR__) . '/config/app.php';

        $this->db = Database::connection();
        $this->userId = Authenticator::userId();

        $lastEventId = $_SERVER['HTTP_LAST_EVENT_ID'] ?? null;

        $this->lastMessageId = (int) (
            $lastEventId !== null && $lastEventId !== ''
                ? $lastEventId
                : ($_GET['after'] ?? 0)
        );

        if ($this->lastMessageId < 0) {
            $this->abort(400, 'Invalid event cursor.');
        }
    }

    public function handle(): void
    {
        $this->sendHeaders();

        ignore_user_abort(true);
        set_time_limit(
            $this->config['sse']['max_execution_time']
        );

        $pollInterval = $this->config['sse']['poll_interval'];
        $heartbeatInterval = $this->config['sse']['heartbeat_interval'];

        $this->lastHeartbeat = time();
        $startedAt = time();

        while (!connection_aborted()) {
            try {
                $this->sendNewMessages();

                if (
                    time() - $this->lastHeartbeat >= $heartbeatInterval
                ) {
                    $this->heartbeat();
                    $this->lastHeartbeat = time();
                }

            } catch (Throwable $e) {
                error_log('SSE error: ' . $e->getMessage());

                $this->sendEvent('stream.error', [
                    'message' => 'Stream temporarily unavailable.',
                ]);

                break;
            }

            if (
                connection_aborted() ||
                (
                    $this->config['sse']['max_execution_time'] > 0 &&
                    time() - $startedAt >= $this->config['sse']['max_execution_time']
                )
            ) {
                break;
            }

            usleep($pollInterval * 1000000);
        }

        exit;
    }

    private function sendNewMessages(): void
    {
        $stmt = $this->db->prepare("
            SELECT
                m.id,
                m.conversation_id,
                m.sender_id,
                m.message,
                m.message_type,
                m.is_read,
                m.read_at,
                m.created_at
            FROM conversation_messages m

            INNER JOIN conversations c
                ON c.id = m.conversation_id

            WHERE m.id > :last_id

              AND c.status = 'ACTIVE'

              AND (
                    c.customer_id = :customer_id
                    OR c.partner_id = :partner_id
              )

            ORDER BY m.id ASC
            LIMIT 100
        ");

        $stmt->execute([
            'last_id' => $this->lastMessageId,
            'customer_id' => $this->userId,
            'partner_id' => $this->userId,
        ]);

        while ($message = $stmt->fetch()) {
            $messageId = (int) $message['id'];

            $message['id'] = $messageId;
            $message['conversation_id'] = (int) $message['conversation_id'];
            $message['sender_id'] = (int) $message['sender_id'];
            $message['is_read'] = (bool) $message['is_read'];

            $message['attachments'] = $this->getAttachments(
                $messageId
            );

            // Cursor harus diperbarui sebelum event dikirim.
            $this->lastMessageId = $messageId;

            $this->sendEvent(
                'message.created',
                $message
            );
        }
    }

    private function getAttachments(int $messageId): array
    {
        $stmt = $this->db->prepare("
            SELECT
                id,
                file_url image_url,
                file_name,
                mime_type,
                file_size
            FROM message_attachments
            WHERE message_id = :message_id
            ORDER BY id ASC
        ");

        $stmt->execute([
            'message_id' => $messageId,
        ]);

        $attachments = $stmt->fetchAll();

        foreach ($attachments as &$attachment) {
            $attachment['id'] = (int) $attachment['id'];

            $attachment['file_size'] =
                $attachment['file_size'] !== null
                    ? (int) $attachment['file_size']
                    : null;
        }

        return $attachments;
    }

    private function sendEvent(
        string $event,
        array $data
    ): void {
        echo 'id: ' . $this->lastMessageId . "\n";

        echo 'event: ' . $event . "\n";

        echo 'data: ' . json_encode(
            $data,
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES |
            JSON_INVALID_UTF8_SUBSTITUTE
        ) . "\n\n";

        $this->flush();
    }

    private function heartbeat(): void
    {
        echo ": heartbeat\n\n";
        $this->flush();
    }

    private function sendHeaders(): void
    {
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        ob_implicit_flush(true);

        flush();
    }

    private function flush(): void
    {
        if (ob_get_level() > 0) {
            ob_flush();
        }

        flush();
    }

    private function abort(
        int $code,
        string $message
    ): never {
        http_response_code($code);

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        echo json_encode([
            'status' => 'error',
            'message' => $message,
            'data' => [],
        ]);

        exit;
    }
}