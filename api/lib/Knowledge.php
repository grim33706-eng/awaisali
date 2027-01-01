<?php
/**
 * Loads the verified portfolio knowledge base (data/knowledge.json), shared
 * with the browser's offline mode so every fact lives in one file.
 */
declare(strict_types=1);

final class Knowledge
{
    private static ?array $data = null;

    public static function all(): array
    {
        if (self::$data === null) {
            $file = PORTFOLIO_ROOT . '/data/knowledge.json';
            $json = is_file($file) ? file_get_contents($file) : false;
            $data = $json !== false ? json_decode($json, true) : null;
            if (!is_array($data)) {
                throw new RuntimeException('data/knowledge.json is missing or is not valid JSON.');
            }
            self::$data = $data;
        }
        return self::$data;
    }

    /** Compact JSON of everything except internal notes, for the system prompt. */
    public static function forPrompt(): string
    {
        $data = self::all();
        unset($data['_readme']);
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }

    /** @return string[] */
    public static function categoryKeys(): array
    {
        return array_keys(self::all()['estimation']['categories'] ?? []);
    }
}
