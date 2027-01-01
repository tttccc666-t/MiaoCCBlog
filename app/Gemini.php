<?php
declare(strict_types=1);

namespace Miao;

/** Auth and CSRF are enforced by Studio before this gateway can be reached. */
final class Gemini
{
    public function __construct(private readonly Database $db) {}

    public function handle(string $endpoint, array $data): array
    {
        $config = new GeminiConfig($this->db);
        $test = $endpoint==='gemini-test';
        $list = $endpoint==='gemini-models';
        $connection = $config->connection($data,$test || $list);
        $client = new GeminiClient($connection['key']);
        $this->db->limit('studio-gemini',20,60);
        // A streaming response must not block autosaves, other tabs or signing out.
        if (session_status()===PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if ($list) {
            return ['models'=>$client->models()];
        }
        $payload = $test ? GeminiPrompt::test() : (new GeminiPrompt($this->db))->build($data,$connection['voice']);
        $meta = !$test && ($data['task'] ?? null)==='publish';
        $stream = !$test && !$meta && ($_SERVER['HTTP_ACCEPT'] ?? '')==='application/x-ndjson';
        $day = $config->reserve($connection['revision']);
        $started = false;
        $emit = static function (array $event) use (&$started): void {
            if (!$started) {
                header('Content-Type: application/x-ndjson; charset=utf-8');
                header('X-Accel-Buffering: no');
                while (ob_get_level()>0 && @ob_end_clean()) {}
                $started = true;
            }
            echo Input::json($event)."\n";
            flush();
        };
        try {
            $result = $client->generate($connection['model'],$payload,
                $stream ? static fn(string $text)=>$emit(['delta'=>$text]) : null);
            $metadata = $meta ? GeminiPrompt::metadata($result['text']) : null;
            $config->complete($day,$result['tokens']);
            $response = ['model'=>$connection['model'],'tokens'=>$result['tokens'],'usage'=>$config->usage()];
            if ($meta) {
                $response['metadata'] = $metadata;
            } elseif (!$test) {
                $response['text'] = $result['text'];
            }
            if (!$started) {
                return $response;
            }
            $emit(['result'=>$response]);
        } catch (\Throwable $e) {
            if (!$started) {
                throw $e;
            }
            // HTTP headers are committed. Never present a partial answer as a completed edit.
            $emit(['error'=>$e instanceof Problem ? $e->getMessage() : '生成未完成，请稍后重试。']);
        }
        exit;
    }
}
