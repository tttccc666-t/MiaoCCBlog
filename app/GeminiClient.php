<?php
declare(strict_types=1);

namespace Miao;

/** Gemini Developer API only. The host, HTTP methods and request headers are server-controlled. */
final class GeminiClient
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta/models';

    public function __construct(private readonly string $key) {}

    private function request(string $path, ?array $payload = null, ?GeminiReply $stream = null): array
    {
        if (!extension_loaded('curl')) {
            throw new Problem('服务器需开启 PHP cURL 扩展才能使用 Gemini。',503);
        }
        $ch = curl_init(self::BASE . $path);
        // Optional fixed TCP relay for a PHP pool with PrivateNetwork=yes.
        // TLS, SNI, certificate checks and the destination URL remain under cURL's control.
        $socket = getenv('MIAO_GEMINI_SOCKET', true);
        if ($socket !== false && $socket !== '') {
            if (!str_starts_with($socket, '/') || !defined('CURLOPT_UNIX_SOCKET_PATH') ||
                !curl_setopt($ch,CURLOPT_UNIX_SOCKET_PATH,$socket)) {
                throw new Problem('无法使用 Gemini 本机通道，请检查服务器配置。',503);
            }
            curl_setopt($ch,CURLOPT_NOPROXY,'*');
        }
        $body = '';
        $received = 0;
        $failure = null;
        $headers = [
            'x-goog-api-key: '.$this->key, 'Content-Type: application/json',
            'Accept: '.($stream ? 'text/event-stream' : 'application/json'),
        ];
        $ready = curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER=>$headers, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_MAXREDIRS=>0,
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYHOST=>2, CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>$stream ? 105 : ($payload ? 38 : 12),
            CURLOPT_WRITEFUNCTION=>static function ($handle,string $chunk) use (&$body,&$received,&$failure,$stream): int {
                $received += strlen($chunk);
                if ($received>4194304 || connection_aborted()) {
                    return 0;
                }
                if ($stream && curl_getinfo($handle,CURLINFO_RESPONSE_CODE)===200) {
                    // Stop cURL before propagating a parse error. PHP 8.1 may invoke its
                    // progress callback again while an exception is pending.
                    try {
                        $stream->feed($chunk);
                    } catch (\Throwable $error) {
                        $failure = $error;
                        return 0;
                    }
                } else {
                    $body .= $chunk;
                }
                return strlen($chunk);
            },
        ]);
        if (!$ready) {
            throw new Problem('无法配置 Gemini 请求，请检查 PHP cURL 设置。',503);
        }
        if ($stream) {
            $progress = defined('CURLOPT_XFERINFOFUNCTION') ? CURLOPT_XFERINFOFUNCTION : CURLOPT_PROGRESSFUNCTION;
            curl_setopt($ch,CURLOPT_NOPROGRESS,false);
            curl_setopt($ch,$progress,static fn(): int => ($stream->stalled() || connection_aborted()) ? 1 : 0);
        }
        if ($payload!==null) {
            curl_setopt($ch,CURLOPT_POST,true);
            curl_setopt($ch,CURLOPT_POSTFIELDS,Input::json($payload));
        }
        $ok = curl_exec($ch);
        if ($failure) {
            throw $failure;
        }
        if (!$ok) {
            if (curl_errno($ch)===CURLE_OPERATION_TIMEDOUT || $stream?->stalled()) {
                throw GeminiReply::failure(504,'');
            }
            throw new Problem('与 Gemini 的连接中断，或返回内容过大。请检查服务器网络后重试。',502);
        }
        $code = curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        if ($code!==200) {
            throw GeminiReply::failure($code,$body);
        }
        return $stream ? [] : GeminiReply::json($body);
    }

    public function models(): array
    {
        $models = [];
        $page = '';
        for ($i=0;$i<3;$i++) {
            $data = $this->request('?pageSize=1000'.$page);
            foreach ($data['models'] ?? [] as $model) {
                if (!is_array($model['supportedGenerationMethods'] ?? null)
                    || !in_array('generateContent',$model['supportedGenerationMethods'],true)) {
                    continue;
                }
                try {
                    $id = GeminiConfig::model($model['name'] ?? '');
                } catch (Problem) {
                    continue;
                }
                if (!preg_match('/-(?:embed[a-z]*|tts|image|live|audio|robotics|computer-use|nano-banana|music)(?:-|$)/',$id)) {
                    $models[] = $id;
                }
            }
            $token = $data['nextPageToken'] ?? '';
            if (!is_string($token) || $token==='' || strlen($token)>1024) {
                break;
            }
            $page = '&pageToken='.rawurlencode($token);
        }
        if (!$models) {
            throw new Problem('未找到可生成文字的 Gemini 模型，请检查项目权限或手动填写模型 ID。',422);
        }
        return array_values(array_unique($models));
    }

    public function generate(string $model, array $payload, ?\Closure $onDelta = null): array
    {
        $reply = new GeminiReply($onDelta);
        $path = '/'.GeminiConfig::model($model);
        if ($onDelta) {
            $this->request($path.':streamGenerateContent?alt=sse',$payload,$reply);
        } else {
            $reply->accept($this->request($path.':generateContent',$payload));
        }
        return $reply->result();
    }
}
