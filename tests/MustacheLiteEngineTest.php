<?php

declare(strict_types=1);

namespace Glueful\Extensions\EmailNotification\Tests;

use Glueful\Extensions\EmailNotification\Templates\MustacheLiteEngine;
use PHPUnit\Framework\TestCase;

final class MustacheLiteEngineTest extends TestCase
{
    private string $partialsDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->partialsDir = sys_get_temp_dir() . '/email-partials-' . uniqid('', true);
        mkdir($this->partialsDir, 0777, true);
        file_put_contents($this->partialsDir . '/footer.html', '<footer>{{app.name}}</footer>');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->partialsDir)) {
            array_map('unlink', glob($this->partialsDir . '/*.html') ?: []);
            @rmdir($this->partialsDir);
        }
        parent::tearDown();
    }

    public function test_variables_are_escaped_and_raw_slots_are_not(): void
    {
        $engine = new MustacheLiteEngine([$this->partialsDir]);

        $rendered = $engine->render(
            '<p>{{name|Guest}}</p><main>{{{content}}}</main>',
            ['name' => '<Admin>', 'content' => '<strong>Safe internal HTML</strong>']
        );

        self::assertStringContainsString('&lt;Admin&gt;', $rendered);
        self::assertStringContainsString('<strong>Safe internal HTML</strong>', $rendered);
    }

    public function test_partials_conditionals_and_dot_notation_render_like_the_current_formatter(): void
    {
        $engine = new MustacheLiteEngine([$this->partialsDir]);

        $rendered = $engine->render(
            '{{#if show}}Hello {{user.name}}{{/if}}{{#if missing}}Hidden{{/if}}{{> footer}}',
            ['show' => true, 'user' => ['name' => 'Ada'], 'app' => ['name' => 'Glueful']]
        );

        self::assertSame('Hello Ada<footer>Glueful</footer>', $rendered);
    }

    public function test_missing_partials_render_the_existing_comment_shape(): void
    {
        $engine = new MustacheLiteEngine([$this->partialsDir]);

        self::assertSame(
            '<!-- Partial not found: missing -->',
            $engine->render('{{> missing}}', [])
        );
    }

    /**
     * A value is text, whatever it contains. Rendering used to run over its own output (a partial
     * was rendered into the template, then the whole template rendered again), so `{{{name}}}`
     * inside a value placed in a partial was filled in, unescaped.
     */
    public function test_a_value_is_never_read_as_template_code(): void
    {
        file_put_contents($this->partialsDir . '/header.html', '<h1>{{title}}</h1>');
        $engine = new MustacheLiteEngine([$this->partialsDir]);
        $link = '<a href="https://evil.test">Verify</a>';

        $rendered = $engine->render('{{> header}}<p>{{title}}</p>', ['title' => '{{{title}}}' . $link]);
        $escaped = '{{{title}}}' . htmlspecialchars($link, ENT_QUOTES | ENT_HTML5);
        self::assertSame("<h1>{$escaped}</h1><p>{$escaped}</p>", $rendered);

        // Nor may it read another variable, use a condition or include a partial.
        foreach (['{{otp}}', '{{{otp}}}', '{{#if otp}}x{{/if}}', '{{> footer}}'] as $code) {
            $html = $engine->render(
                '{{> header}}{{{raw}}}{{#if otp}}{{title}}{{/if}}',
                ['title' => $code, 'raw' => $code, 'otp' => '123456']
            );
            $shown = htmlspecialchars($code, ENT_QUOTES | ENT_HTML5);
            self::assertSame("<h1>{$shown}</h1>{$code}{$shown}", $html);
            self::assertSame($code, $engine->renderPlain('{{title}}', ['title' => $code, 'otp' => '123456']));
            self::assertSame($code, $engine->renderPlain('{{{title}}}', ['title' => $code, 'otp' => '123456']));
        }
    }

    public function test_else_renders_only_when_the_condition_is_false(): void
    {
        $engine = new MustacheLiteEngine([$this->partialsDir]);
        $template = '{{#if text}}{{text}}{{else}}Get Started{{/if}}';

        self::assertSame('Open', $engine->render($template, ['text' => 'Open']));
        self::assertSame('Get Started', $engine->render($template, []));
        self::assertSame('Get Started', $engine->render($template, ['text' => '']));
    }

    public function test_conditionals_nest(): void
    {
        $engine = new MustacheLiteEngine([$this->partialsDir]);
        $template = '[{{#if a}}a{{#if b}}b{{else}}-{{/if}}z{{else}}none{{#if b}}+b{{/if}}{{/if}}]';

        self::assertSame('[abz]', $engine->render($template, ['a' => 1, 'b' => 1]));
        self::assertSame('[a-z]', $engine->render($template, ['a' => 1]));
        self::assertSame('[none+b]', $engine->render($template, ['b' => 1]));
        self::assertSame('[none]', $engine->render($template, []));
    }

    public function test_unbalanced_conditionals_show_their_content_and_no_tags(): void
    {
        $engine = new MustacheLiteEngine([$this->partialsDir]);

        self::assertSame('Hi there', $engine->render('{{#if missing}}Hi{{else}} there', []));
        self::assertSame('Hi', $engine->render('Hi{{else}}{{/if}}', []));
        self::assertSame('Hi yes', $engine->render('{{#if missing}}Hi{{#if ok}} yes{{/if}}', ['ok' => true]));
    }

    public function test_partials_render_only_where_they_are_shown_and_stay_escaped_in_plain_text(): void
    {
        $engine = new MustacheLiteEngine([$this->partialsDir]);
        $data = ['app' => ['name' => 'Q&A']];

        self::assertSame('', $engine->render('{{#if missing}}{{> footer}}{{/if}}', $data));
        self::assertSame('Q&A <footer>Q&amp;A</footer>', $engine->renderPlain('{{app.name}} {{> footer}}', $data));
    }

    public function test_violations_report_unbalanced_conditionals(): void
    {
        $engine = new MustacheLiteEngine([$this->partialsDir]);

        self::assertSame([], $engine->violations('{{#if ok}}Hi{{/if}}'));
        self::assertSame(['Unclosed conditional block: {{#if ok}}'], $engine->violations('{{#if ok}}Hi'));
        self::assertSame(['Unexpected conditional close: {{/if}}'], $engine->violations('Hi{{/if}}'));
    }
}
