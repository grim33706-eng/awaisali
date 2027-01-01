<?php
/**
 * Portfolio AI chat endpoint.
 *
 *   GET  ?session=TOKEN                          → transcript + pending inquiry
 *   POST {"action":"message", "session", "message"} → AI reply (+ estimate / pending_inquiry)
 *   POST {"action":"confirm_inquiry", "session"}  → saves the pending inquiry (visitor clicked Confirm)
 *   POST {"action":"reset", "session"}            → deletes the conversation (privacy control)
 */
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib/Assistant.php';
boot_api();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $conversation = ConversationStore::find(clean_text($_GET['session'] ?? '', 64));
    if (!$conversation) {
        json_response(['ok' => true, 'session' => null, 'messages' => [], 'pending_inquiry' => null]);
    }
    json_response([
        'ok' => true,
        'session' => $conversation['session_token'],
        'messages' => ConversationStore::transcript((int) $conversation['id']),
        'pending_inquiry' => json_decode((string) ($conversation['pending_inquiry'] ?? ''), true) ?: null,
    ]);
}

require_method('POST');
$body = read_json();
$action = (string) ($body['action'] ?? 'message');
$token = clean_text($body['session'] ?? '', 64);

switch ($action) {
    case 'reset':
        $deleted = $token !== '' && ConversationStore::delete($token);
        json_response(['ok' => true, 'deleted' => $deleted]);

    case 'confirm_inquiry':
        $conversation = ConversationStore::find($token);
        if (!$conversation || empty($conversation['pending_inquiry'])) {
            json_error('There is no inquiry waiting for confirmation. Please ask the assistant to prepare it again.', 409);
        }
        if (!rate_limit('inquiry_day', (int) config('chat.max_inquiries_per_day', 3), 86400)) {
            json_error('You have already sent several inquiries today. Please email engineerawaius@gmail.com instead.', 429);
        }
        $saved = ConversationStore::confirmInquiry($conversation);
        $reply = sprintf(
            "Your inquiry has been sent. Your reference is **%s**. Awais will reply to %s. Is there anything else I can help with?",
            $saved['reference'],
            $saved['email']
        );
        ConversationStore::logMessage((int) $conversation['id'], 'assistant', $reply, null, ['inquiry_reference' => $saved['reference']]);
        json_response(['ok' => true, 'reference' => $saved['reference'], 'reply' => $reply]);

    case 'message':
        $message = clean_text($body['message'] ?? '', 1500);
        if ($message === '') {
            json_error('Please type a message.', 422);
        }
        if (!PortfolioAssistant::isConfigured()) {
            json_error('The AI assistant is offline right now.', 503);
        }
        if (!rate_limit('chat', (int) config('chat.rate_limit', 12), (int) config('chat.rate_window', 300))
            || !rate_limit('chat_day', (int) config('chat.daily_limit', 120), 86400)) {
            json_error("You're sending messages quickly. Please wait a moment and try again.", 429);
        }

        $conversation = ConversationStore::findOrCreate($token);
        $id = (int) $conversation['id'];
        if ((int) $conversation['message_count'] >= (int) config('chat.max_turns', 50)) {
            json_error('This conversation has reached its limit. Start a new conversation or use the contact form.', 429, [
                'session' => $conversation['session_token'],
            ]);
        }
        if (!ConversationStore::lock($id)) {
            json_error('Still working on your previous message.', 409, ['session' => $conversation['session_token']]);
        }

        try {
            $result = (new PortfolioAssistant($conversation))->respond($message);
        } catch (AssistantException $e) {
            ConversationStore::unlock($id);
            json_error($e->getMessage(), 502, ['session' => $conversation['session_token']]);
        }
        ConversationStore::unlock($id);

        json_response([
            'ok' => true,
            'session' => $conversation['session_token'],
            'reply' => $result['reply'],
            'estimate' => $result['estimate'],
            'pending_inquiry' => $result['pending_inquiry'],
        ]);

    default:
        json_error('Unknown action.', 400);
}
