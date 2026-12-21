<?php

declare(strict_types=1);

namespace Glueful\Extensions\EmailNotification\Templates;

final class MustacheLiteEngine implements TemplateEngine
{
    /** Override-store key prefix for partials (partial.header, partial.styles, …). */
    public const PARTIAL_KEY_PREFIX = 'partial.';

    /**
     * @param list<string> $partialPaths
     */
    public function __construct(
        private readonly array $partialPaths = [__DIR__ . '/html/partials'],
        private readonly string $extension = '.html',
        /** DB-first partial resolution: an override row beats the shipped file. */
        private readonly ?OverrideRepository $overrides = null
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data): string
    {
        return $this->renderWith($template, $data, escape: true);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function renderPlain(string $template, array $data): string
    {
        return $this->renderWith($template, $data, escape: false);
    }

    /**
     * One pass over the template, appending each tag's output to the result. The output is never
     * read again: a value is text whatever it contains, so `{{{name}}}` typed into a name cannot
     * fill in another variable or slip past the escaping.
     *
     * @param array<string, mixed> $data
     */
    private function renderWith(string $template, array $data, bool $escape): string
    {
        $tokens = $this->tokenize($template);
        $blocks = $this->conditionalBlocks($tokens);
        $output = '';

        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            [$type, $value] = $tokens[$i];

            if ($type === 'text') {
                $output .= $value;
            } elseif ($type === 'raw') {
                $output .= $this->resolveValue($value, $data, null) ?? '';
            } elseif ($type === 'partial') {
                $output .= $this->includePartial($value, $data);
            } elseif ($type === 'variable') {
                $output .= $this->variable($value, $data, $escape);
            } elseif ($type === 'if' && isset($blocks[$i]) && !$this->truthy($value, $data)) {
                $i = $blocks[$i];
            } elseif ($type === 'else' && isset($blocks[$i])) {
                // Reached only from the branch that was shown: skip the other one.
                $i = $blocks[$i];
            }
        }

        return $output;
    }

    /**
     * @return list<array{0: string, 1: string}> type (text, raw, partial, if, else, endif,
     *                                           variable) and its text, key or partial name
     */
    private function tokenize(string $template): array
    {
        $parts = preg_split(
            '/(\{\{\{\s*[a-zA-Z0-9_\.]+\s*\}\}\}|\{\{[^}]+\}\})/',
            $template,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        if ($parts === false) {
            return [['text', $template]];
        }

        $tokens = [];
        foreach ($parts as $index => $part) {
            // Odd parts are the captured tags; even ones the text between them.
            if ($index % 2 === 0) {
                $tokens[] = ['text', $part];
            } elseif (preg_match('/^\{\{\{\s*([a-zA-Z0-9_\.]+)\s*\}\}\}$/', $part, $match) === 1) {
                $tokens[] = ['raw', $match[1]];
            } elseif (preg_match('/^\{\{>\s+([a-zA-Z0-9_\-\.\/]+)\}\}$/', $part, $match) === 1) {
                $tokens[] = ['partial', $match[1]];
            } elseif (preg_match('/^\{\{#if\s+([a-zA-Z0-9_\.]+)\}\}$/', $part, $match) === 1) {
                $tokens[] = ['if', $match[1]];
            } elseif ($part === '{{else}}') {
                $tokens[] = ['else', ''];
            } elseif ($part === '{{/if}}') {
                $tokens[] = ['endif', ''];
            } else {
                $tokens[] = ['variable', substr($part, 2, -2)];
            }
        }

        return $tokens;
    }

    /**
     * Where rendering continues after a skipped branch: an `if` maps to its `else`, or to its
     * `endif` without one, and an `else` to its `endif`. Unbalanced tags are left out, so an
     * unclosed `if` shows its content.
     *
     * @param list<array{0: string, 1: string}> $tokens
     * @return array<int, int>
     */
    private function conditionalBlocks(array $tokens): array
    {
        $blocks = [];
        $open = [];

        foreach ($tokens as $i => [$type]) {
            if ($type === 'if') {
                $open[] = ['if' => $i, 'else' => null];
            } elseif ($type === 'else' && $open !== []) {
                $open[count($open) - 1]['else'] ??= $i;
            } elseif ($type === 'endif' && $open !== []) {
                $block = array_pop($open);
                $blocks[$block['if']] = $block['else'] ?? $i;
                if ($block['else'] !== null) {
                    $blocks[$block['else']] = $i;
                }
            }
        }

        return $blocks;
    }

    /**
     * `key` or `key|default text`.
     *
     * @param array<string, mixed> $data
     */
    private function variable(string $expression, array $data, bool $escape): string
    {
        $parts = explode('|', $expression);
        $value = $this->resolveValue(trim($parts[0]), $data, trim($parts[1] ?? ''));

        return $escape ? $this->escape($value) : ($value ?? '');
    }

    /**
     * @return list<string>
     */
    public function violations(string $template): array
    {
        $violations = [];
        $stack = [];
        preg_match_all('/\{\{(#if\s+([a-zA-Z0-9_\.]+)|\/if)\}\}/', $template, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            $token = (string) $match[1];
            if (str_starts_with($token, '#if ')) {
                $stack[] = isset($match[2]) ? (string) $match[2] : '';
                continue;
            }

            if ($stack === []) {
                $violations[] = 'Unexpected conditional close: {{/if}}';
                continue;
            }

            array_pop($stack);
        }

        foreach (array_reverse($stack) as $variable) {
            $violations[] = "Unclosed conditional block: {{#if {$variable}}}";
        }

        return $violations;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function includePartial(string $partialName, array $data): string
    {
        // Admin-overridden partial (partial.{name} in the template store) wins
        // over the shipped file — same precedence as templates themselves.
        $override = $this->overrides?->find(self::PARTIAL_KEY_PREFIX . $partialName);
        if ($override !== null) {
            return $this->render($override['body'], $data);
        }

        foreach ($this->partialPaths as $basePath) {
            $partialFile = rtrim($basePath, '/') . '/' . $partialName . $this->extension;
            if (!is_file($partialFile)) {
                continue;
            }

            $partialContent = file_get_contents($partialFile);
            if (is_string($partialContent)) {
                return $this->render($partialContent, $data);
            }
        }

        return '<!-- Partial not found: ' . $partialName . ' -->';
    }

    /**
     * @param array<string, mixed> $data
     */
    private function truthy(string $key, array $data): bool
    {
        $value = $this->resolveMixed($key, $data);

        return $value !== null && (bool) $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function resolveValue(string $key, array $data, ?string $default): ?string
    {
        $value = $this->resolveMixed($key, $data);

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function resolveMixed(string $key, array $data): mixed
    {
        if (strpos($key, '.') === false) {
            return $data[$key] ?? null;
        }

        $value = $data;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return null;
            }

            $value = $value[$part];
        }

        return $value;
    }

    private function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
