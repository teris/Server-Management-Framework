<?php
declare(strict_types=1);
namespace Smf\WebUi\Core;

/** JSON diagnostics contain a position only, never submitted values. */
final class JsonConfigError extends \RuntimeException
{
    public readonly int $lineNumber;
    public function __construct(string $json)
    {
        $position = new JsonConfigPosition($json);
        $this->lineNumber = $position->line();
        parent::__construct('configuration_json_line');
    }
}

/** Small position scanner, used only after PHP's JSON decoder rejects input. */
final class JsonConfigPosition
{
    private int $offset = 0;
    public function __construct(private readonly string $json) {}
    private function space(): void { $this->offset += strspn($this->json, " \r\n\t", $this->offset); }
    private function token(): string { return $this->json[$this->offset] ?? ''; }
    private function fail(): never { throw new \RuntimeException(); }
    private function string(): void
    {
        $start = $this->offset++;
        while ($this->offset < strlen($this->json)) {
            $char = $this->json[$this->offset++];
            if (ord($char) < 32) { $this->offset--; $this->fail(); }
            if ($char === '\\') {
                $escape = $this->token();
                if (!in_array($escape, ['"','\\','/','b','f','n','r','t','u'], true)) $this->fail();
                $this->offset++;
                if ($escape === 'u') {
                    for ($i=0; $i<4; $i++) {
                        if ($this->token() === '' || !ctype_xdigit($this->token())) $this->fail();
                        $this->offset++;
                    }
                }
            } elseif ($char === '"') {
                try { json_decode(substr($this->json, $start, $this->offset-$start), flags: JSON_THROW_ON_ERROR); }
                catch (\JsonException) { $this->offset=$start; $this->fail(); }
                return;
            }
        }
        $this->fail();
    }
    private function value(int $depth): void
    {
        $this->space();
        if ($depth > 512) $this->fail();
        $token = $this->token();
        if ($token === '"') { $this->string(); return; }
        if ($token === '{' || $token === '[') {
            $end = $token === '{' ? '}' : ']'; $this->offset++; $this->space();
            if ($this->token() === $end) { $this->offset++; return; }
            while (true) {
                $this->space();
                if ($token === '{') {
                    if ($this->token() !== '"') $this->fail();
                    $this->string(); $this->space();
                    if ($this->token() !== ':') $this->fail();
                    $this->offset++;
                }
                $this->value($depth+1); $this->space();
                if ($this->token() === $end) { $this->offset++; return; }
                if ($this->token() !== ',') $this->fail();
                $this->offset++;
            }
        }
        if (preg_match('/\G(?:true|false|null|-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?)/A', $this->json, $match, 0, $this->offset)) {
            $this->offset += strlen($match[0]); return;
        }
        $this->fail();
    }
    public function line(): int
    {
        try { $this->value(0); $this->space(); } catch (\RuntimeException) {}
        return 1 + substr_count(substr($this->json, 0, $this->offset), "\n");
    }
}
