<?php
/**
 * Persistence for chat conversations, readable message logs and the
 * inquiry-confirmation flow.
 */
declare(strict_types=1);

final class ConversationStore
{
    public static function find(?string $token): ?array
    {
        if (!$token || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        return db_one('SELECT * FROM chat_conversations WHERE session_token = :t', ['t' => $token]);
    }

    public static function findOrCreate(?string $token): array
    {
        $existing = self::find($token);
        if ($existing) {
            return $existing;
        }
        $token = bin2hex(random_bytes(32));
        db_query(
            'INSERT INTO chat_conversations (session_token, ip_hash, user_agent) VALUES (:t, :ip, :ua)',
            [
                't' => $token,
                'ip' => hash_ip(client_ip()),
                'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            ]
        );
        self::purgeOld();
        return db_one('SELECT * FROM chat_conversations WHERE session_token = :t', ['t' => $token]);
    }

    public static function reload(int $id): array
    {
        return db_one('SELECT * FROM chat_conversations WHERE id = :id', ['id' => $id]) ?? [];
    }

    public static function logMessage(int $conversationId, string $role, string $content, ?string $toolName = null, ?array $meta = null): void
    {
        db_query(
            'INSERT INTO chat_messages (conversation_id, role, content, tool_name, metadata) VALUES (:c, :r, :content, :t, :m)',
            [
                'c' => $conversationId,
                'r' => $role,
                'content' => $content,
                't' => $toolName,
                'm' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ]
        );
        if ($role === 'user') {
            db_query('UPDATE chat_conversations SET message_count = message_count + 1 WHERE id = :id', ['id' => $conversationId]);
        }
    }

    public static function saveHistory(int $conversationId, array $history, array $usage): void
    {
        db_query(
            'UPDATE chat_conversations SET api_history = :h, input_tokens = input_tokens + :i,
                output_tokens = output_tokens + :o WHERE id = :id',
            [
                'h' => json_encode($history, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'i' => (int) ($usage['input'] ?? 0),
                'o' => (int) ($usage['output'] ?? 0),
                'id' => $conversationId,
            ]
        );
    }

    public static function mergeRequirements(int $conversationId, ?string $category, array $requirements): array
    {
        $row = self::reload($conversationId);
        $current = json_decode((string) ($row['requirements'] ?? ''), true) ?: [];
        foreach ($requirements as $key => $value) {
            if ($value !== null && $value !== '' && $value !== []) {
                $current[$key] = $value;
            }
        }
        db_query(
            'UPDATE chat_conversations SET requirements = :r, project_category = COALESCE(:c, project_category) WHERE id = :id',
            [
                'r' => json_encode($current, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'c' => $category ?: null,
                'id' => $conversationId,
            ]
        );
        return $current;
    }

    public static function setEstimate(int $conversationId, array $estimate): void
    {
        db_query(
            'UPDATE chat_conversations SET last_estimate = :e, project_category = COALESCE(project_category, :c) WHERE id = :id',
            ['e' => json_encode($estimate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'c' => $estimate['category'] ?? null, 'id' => $conversationId]
        );
    }

    public static function setPendingInquiry(int $conversationId, ?array $inquiry): void
    {
        db_query(
            'UPDATE chat_conversations SET pending_inquiry = :p WHERE id = :id',
            ['p' => $inquiry ? json_encode($inquiry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, 'id' => $conversationId]
        );
    }

    public static function setPendingNote(int $conversationId, ?string $note): void
    {
        db_query('UPDATE chat_conversations SET pending_note = :n WHERE id = :id', ['n' => $note, 'id' => $conversationId]);
    }

    /** Visible transcript (visitor + assistant) for restoring the widget. */
    public static function transcript(int $conversationId): array
    {
        $rows = db_all(
            "SELECT role, content, metadata, created_at FROM chat_messages
             WHERE conversation_id = :c AND role IN ('user','assistant') ORDER BY id",
            ['c' => $conversationId]
        );
        return array_map(static function ($r) {
            $meta = json_decode((string) ($r['metadata'] ?? ''), true) ?: [];
            return [
                'role' => $r['role'],
                'text' => $r['content'],
                'estimate' => $meta['estimate'] ?? null,
                'inquiry_reference' => $meta['inquiry_reference'] ?? null,
                'at' => $r['created_at'],
            ];
        }, $rows);
    }

    /** Privacy control: delete the conversation and its messages. Submitted inquiries are kept. */
    public static function delete(string $token): bool
    {
        $row = self::find($token);
        if (!$row) {
            return false;
        }
        db_query('DELETE FROM chat_conversations WHERE id = :id', ['id' => $row['id']]);
        return true;
    }

    /** Save the pending inquiry once the visitor clicks Confirm. */
    public static function confirmInquiry(array $conversation): array
    {
        $pending = json_decode((string) ($conversation['pending_inquiry'] ?? ''), true);
        if (!is_array($pending)) {
            throw new RuntimeException('There is no inquiry waiting for confirmation.');
        }

        $reference = '';
        for ($i = 0; $i < 5; $i++) {
            $candidate = 'PI-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
            if (!db_one('SELECT id FROM project_inquiries WHERE reference = :r', ['r' => $candidate])) {
                $reference = $candidate;
                break;
            }
        }
        if ($reference === '') {
            throw new RuntimeException('Could not create an inquiry reference.');
        }

        $estimate = json_decode((string) ($conversation['last_estimate'] ?? ''), true);
        db_query(
            'INSERT INTO project_inquiries
                (reference, conversation_id, name, email, phone, project_category, description, features, budget, timeline, estimate, ip_hash)
             VALUES (:ref, :cid, :name, :email, :phone, :cat, :descr, :features, :budget, :timeline, :est, :ip)',
            [
                'ref' => $reference,
                'cid' => $conversation['id'],
                'name' => $pending['name'],
                'email' => $pending['email'],
                'phone' => $pending['phone'] ?: null,
                'cat' => $conversation['project_category'] ?: null,
                'descr' => $pending['project_description'],
                'features' => $pending['features'] ?: null,
                'budget' => $pending['budget'] ?: null,
                'timeline' => $pending['timeline'] ?: null,
                'est' => $estimate ? json_encode($estimate, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                'ip' => hash_ip(client_ip()),
            ]
        );
        $inquiryId = (int) db()->lastInsertId();

        $emailSent = Mailer::notifyOwner('New project inquiry ' . $reference . ' from ' . $pending['name'], [
            'Reference' => $reference,
            'Name' => $pending['name'],
            'Email' => $pending['email'],
            'Phone' => $pending['phone'] ?? '',
            'Project type' => $conversation['project_category'] ?? '',
            'Description' => $pending['project_description'],
            'Features' => $pending['features'] ?? '',
            'Budget' => $pending['budget'] ?? '',
            'Timeline' => $pending['timeline'] ?? '',
            'Estimate shown' => $estimate['total_label'] ?? '',
        ], $pending['email'], $pending['name']);
        if ($emailSent) {
            db_query('UPDATE project_inquiries SET email_sent = 1 WHERE id = :id', ['id' => $inquiryId]);
        }

        self::setPendingInquiry((int) $conversation['id'], null);
        self::setPendingNote(
            (int) $conversation['id'],
            "The visitor clicked Confirm and the website saved their project inquiry successfully. Reference: $reference."
        );
        return ['reference' => $reference, 'name' => $pending['name'], 'email' => $pending['email']];
    }

    public static function lock(int $conversationId): bool
    {
        return (int) (db_one('SELECT GET_LOCK(:n, 0) AS l', ['n' => 'pf_chat_' . $conversationId])['l'] ?? 0) === 1;
    }

    public static function unlock(int $conversationId): void
    {
        db_query('SELECT RELEASE_LOCK(:n)', ['n' => 'pf_chat_' . $conversationId]);
    }

    /** Retention: drop old conversations now and then. */
    private static function purgeOld(): void
    {
        $days = (int) config('chat.retention_days', 60);
        if ($days > 0 && random_int(1, 20) === 1) {
            db_query('DELETE FROM chat_conversations WHERE updated_at < (NOW() - INTERVAL :d DAY)', ['d' => $days]);
        }
    }
}
