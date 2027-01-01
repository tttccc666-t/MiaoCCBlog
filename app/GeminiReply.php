<?php
declare(strict_types=1);

namespace Miao;

/** Decodes both complete GenerateContentResponse objects and the SSE variant.
 * Do not relay raw provider events, model thoughts, signatures or error bodies. */
final class GeminiReply
{
    private string $buffer = '';
    private string $text = '';
    private string $finish = '';
    private int $tokens = 0;
    private int $lastText;

    public function __construct(private readonly ?\Closure $onDelta = null)
    {
        $this->lastText = hrtime(true);
    }

    // Internal heartbeats and thought parts do not reset the browser-facing gateway's timeout.
    public function stalled(): bool
    {
        return hrtime(true) - $this->lastText >= 35_000_000_000;
    }

    public static function failure(int $code, string $body): Problem
    {
        // Classify without exposing the upstream response (including possible credentials).
        if ($code===429 || str_contains($body,'RESOURCE_EXHAUSTED')) {
            return new Problem('Gemini 当前配额不足或调用过快。请稍后重试，或在 AI Studio 检查用量。',429);
        }
        if ($code===401 || str_contains($body,'API_KEY_INVALID') || str_contains($body,'API_KEY_EXPIRED')) {
            return new Problem('Gemini 密钥无效或已过期。新密钥可稍等一分钟后重试。',422);
        }
        if (stripos($body,'location is not supported')!==false || stripos($body,'country is not supported')!==false) {
            return new Problem('此服务器所在地区暂不支持该 Gemini API 服务，请查看 Google 可用地区。',422);
        }
        return match ($code) {
            403 => new Problem('Google 拒绝访问。请检查密钥限制、项目权限和所选模型的可用性。',422),
            404 => new Problem('该模型不可用，请刷新模型列表并选择支持内容生成的 Gemini 模型。',422),
            400,413 => new Problem('Gemini 未接受本次请求，请检查密钥、模型能力和输入长度。',422),
            408,504 => new Problem('等待 Gemini 响应超时，请稍后重试或缩短选段。',504),
            500,502,503 => new Problem('Gemini 服务暂时繁忙，请稍后重试。',503),
            default => new Problem('Gemini 接口返回异常，请稍后重试。',502),
        };
    }

    public static function json(string $json): array
    {
        $value = json_decode($json,true,64);
        if (!is_array($value)) {
            throw new Problem('无法读取 Gemini 响应，请稍后重试。',502);
        }
        if (isset($value['error'])) {
            throw self::failure((int)($value['error']['code'] ?? 0),$json);
        }
        return $value;
    }

    public function accept(array $event): void
    {
        if (!empty($event['promptFeedback']['blockReason'])) {
            throw new Problem('Gemini 未处理这段内容，请调整文本或要求。',422);
        }
        $candidate = $event['candidates'][0] ?? [];
        $reason = $candidate['finishReason'] ?? '';
        if ($reason==='MAX_TOKENS') {
            throw new Problem('生成达到长度上限，结果不完整。请缩小选段或要求更简短的回答。',422);
        }
        if ($reason && $reason!=='FINISH_REASON_UNSPECIFIED') {
            if ($reason!=='STOP') {
                throw new Problem('Gemini 未完成本次生成，请调整内容或更换模型。',422);
            }
            $this->finish = $reason;
        }
        $usage = $event['usageMetadata']['totalTokenCount'] ?? 0;
        if (is_int($usage) && $usage>0 && $usage<=10000000) {
            $this->tokens = $usage;
        }
        $parts = $candidate['content']['parts'] ?? [];
        if (!is_array($parts)) {
            throw new Problem('Gemini 返回的内容格式异常。',502);
        }
        foreach ($parts as $part) {
            if (!empty($part['thought']) || !is_string($part['text'] ?? null) || $part['text']==='') {
                continue;
            }
            $chunk = $part['text'];
            if (strlen($this->text)+strlen($chunk)>512000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$chunk)) {
                throw new Problem('Gemini 的回复过长或包含不可用字符。',502);
            }
            $this->text .= $chunk;
            if ($this->onDelta) {
                $this->lastText = hrtime(true);
                ($this->onDelta)($chunk);
            }
        }
    }

    public function feed(string $chunk): void
    {
        // cURL can split an event anywhere, including in the middle of a UTF-8 character.
        $this->buffer .= $chunk;
        while (preg_match('/\r?\n\r?\n/',$this->buffer,$end,PREG_OFFSET_CAPTURE)) {
            $block = substr($this->buffer,0,$end[0][1]);
            $this->buffer = substr($this->buffer,$end[0][1]+strlen($end[0][0]));
            $lines = [];
            foreach (explode("\n",$block) as $line) {
                if (str_starts_with($line,'data:')) {
                    $lines[] = ltrim(substr($line,5));
                }
            }
            $data = trim(implode("\n",$lines));
            if ($data!=='' && $data!=='[DONE]') {
                $this->accept(self::json($data));
            }
        }
    }

    public function result(): array
    {
        if (trim($this->buffer)!=='') {
            $this->feed("\n\n");
        }
        if ($this->finish!=='STOP' || trim($this->text)==='') {
            throw new Problem('没有收到完整的文字回复，请稍后重试或选择其他模型。',502);
        }
        return ['text'=>trim(str_replace(["\r\n","\r"],"\n",$this->text)), 'tokens'=>$this->tokens];
    }
}
