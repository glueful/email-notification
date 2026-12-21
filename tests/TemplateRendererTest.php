<?php

declare(strict_types=1);

namespace Glueful\Extensions\EmailNotification\Tests;

use Glueful\Database\Connection;
use Glueful\Extensions\Contracts\Email\EmailTemplateDefinition;
use Glueful\Extensions\EmailNotification\Database\Migrations\CreateEmailTemplatesTable;
use Glueful\Extensions\EmailNotification\Templates\BuiltInDefinitions;
use Glueful\Extensions\EmailNotification\Templates\DefinitionRegistry;
use Glueful\Extensions\EmailNotification\Templates\MustacheLiteEngine;
use Glueful\Extensions\EmailNotification\Templates\OverrideRepository;
use Glueful\Extensions\EmailNotification\Templates\TemplateRenderer;
use PHPUnit\Framework\TestCase;

final class TemplateRendererTest extends TestCase
{
    private function connection(): Connection
    {
        return new Connection([
            'engine' => 'sqlite',
            'sqlite' => ['primary' => ':memory:'],
            'pooling' => ['enabled' => false],
        ]);
    }

    private function registry(): DefinitionRegistry
    {
        $registry = new DefinitionRegistry();
        $registry->register(new EmailTemplateDefinition(
            key: 'demo',
            label: 'Demo',
            description: 'Demo template.',
            defaultSubject: 'Default {{name}}',
            defaultBody: '<p>Default {{name}}</p>',
            placeholders: [],
            owner: 'test'
        ));

        return $registry;
    }

    private function renderer(Connection $connection): TemplateRenderer
    {
        return new TemplateRenderer(
            $this->registry(),
            new OverrideRepository($connection),
            new MustacheLiteEngine([__DIR__ . '/../src/Templates/html/partials'])
        );
    }

    public function test_unknown_template_key_throws(): void
    {
        $connection = $this->connection();
        (new CreateEmailTemplatesTable())->up($connection->getSchemaBuilder());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("Unknown email template 'missing'");

        $this->renderer($connection)->render('missing', []);
    }

    public function test_subjects_interpolate_raw_never_html_escaped(): void
    {
        // Review fix: a subject header is not HTML — 'Q&A Hub' must not
        // arrive as 'Q&amp;A Hub'. Bodies keep escaping.
        $connection = $this->connection();
        (new CreateEmailTemplatesTable())->up($connection->getSchemaBuilder());

        $rendered = $this->renderer($connection)->render('demo', ['name' => 'Q&A Hub']);

        self::assertSame('Default Q&A Hub', $rendered['subject']);
        self::assertStringContainsString('Q&amp;A Hub', $rendered['html']); // body still escapes
    }

    public function test_override_beats_default_and_subject_is_template_owned(): void
    {
        $connection = $this->connection();
        (new CreateEmailTemplatesTable())->up($connection->getSchemaBuilder());
        $overrides = new OverrideRepository($connection);
        $overrides->save('demo', 'Override {{name}}', '<p>Override {{name}}</p>', null);

        $rendered = $this->renderer($connection)->render('demo', [
            'name' => 'Ada',
            'subject' => 'Caller supplied subject',
        ]);

        self::assertSame('Override Ada', $rendered['subject']);
        self::assertStringContainsString('<p>Override Ada</p>', $rendered['html']);
        self::assertStringContainsString('<div class="content">', $rendered['html']);
        self::assertStringNotContainsString('Caller supplied subject', $rendered['html']);
    }

    public function test_default_definition_renders_when_no_override_exists(): void
    {
        $connection = $this->connection();
        (new CreateEmailTemplatesTable())->up($connection->getSchemaBuilder());

        $rendered = $this->renderer($connection)->render('demo', ['name' => 'Ada']);

        self::assertSame('Default Ada', $rendered['subject']);
        self::assertStringContainsString('<p>Default Ada</p>', $rendered['html']);
    }

    /** @return array{0: TemplateRenderer, 1: OverrideRepository} */
    private function headedRenderer(): array
    {
        $connection = $this->connection();
        (new CreateEmailTemplatesTable())->up($connection->getSchemaBuilder());
        $overrides = new OverrideRepository($connection);
        $registry = new DefinitionRegistry();
        $registry->register(new EmailTemplateDefinition(
            key: 'headed',
            label: 'Headed',
            description: 'Includes the shared header, as every shipped template does.',
            defaultSubject: 'Order {{number}} at {{store}}',
            defaultBody: "{{> header}}\n<div class=\"message\">Thanks</div>",
            placeholders: [],
            owner: 'test'
        ));
        $engine = new MustacheLiteEngine([__DIR__ . '/../src/Templates/html/partials'], '.html', $overrides);

        return [new TemplateRenderer($registry, $overrides, $engine), $overrides];
    }

    public function test_the_header_heading_is_the_rendered_subject(): void
    {
        // The header is included by the BODY, which used to render before the title was known,
        // so every email was headed with the word "subject" (the text after the `|`).
        [$renderer] = $this->headedRenderer();

        $rendered = $renderer->render('headed', ['number' => 'ORD-1', 'store' => 'Q&A Hub']);

        self::assertSame('Order ORD-1 at Q&A Hub', $rendered['subject']);
        self::assertStringContainsString('<h1>Order ORD-1 at Q&amp;A Hub</h1>', $rendered['html']);
        self::assertStringNotContainsString('>subject<', $rendered['html']);
    }

    public function test_the_heading_follows_an_edited_subject_and_an_edited_header(): void
    {
        [$renderer, $overrides] = $this->headedRenderer();
        $overrides->save('headed', 'Edited {{number}}', '{{> header}}<p>Edited</p>', null);
        // A header saved before the shipped one changed still carries the old placeholder.
        $overrides->save('partial.header', 'Header', '<h1 class="mine">{{title|subject}}</h1>', null);

        $rendered = $renderer->render('headed', ['number' => 'ORD-1', 'store' => 'Shop']);

        self::assertStringContainsString('<h1 class="mine">Edited ORD-1</h1>', $rendered['html']);
    }

    public function test_a_title_the_sender_passed_is_the_heading_and_a_blank_one_is_not(): void
    {
        [$renderer] = $this->headedRenderer();
        $data = ['number' => 'ORD-1', 'store' => 'Shop'];

        $own = $renderer->render('headed', $data + ['title' => 'My heading']);
        self::assertStringContainsString('<h1>My heading</h1>', $own['html']);
        self::assertSame('Order ORD-1 at Shop', $own['subject']);

        foreach ([null, ''] as $blank) {
            $html = $renderer->render('headed', $data + ['title' => $blank])['html'];
            self::assertStringContainsString('<h1>Order ORD-1 at Shop</h1>', $html);
        }
    }

    public function test_a_value_in_the_subject_cannot_put_html_in_the_heading(): void
    {
        [$renderer] = $this->headedRenderer();
        $name = '{{{store}}}<a href="https://evil.test">Verify account</a>';

        $rendered = $renderer->render('headed', ['number' => 'ORD-1', 'store' => $name]);

        self::assertSame("Order ORD-1 at {$name}", $rendered['subject']);
        self::assertStringNotContainsString('<a href="https://evil.test"', $rendered['html']);
        self::assertStringContainsString(
            '<h1>Order ORD-1 at ' . htmlspecialchars($name, ENT_QUOTES | ENT_HTML5) . '</h1>',
            $rendered['html']
        );
    }

    public function test_the_default_and_welcome_buttons_read_one_label_or_are_absent(): void
    {
        $connection = $this->connection();
        (new CreateEmailTemplatesTable())->up($connection->getSchemaBuilder());
        $registry = new DefinitionRegistry();
        $registry->register(...BuiltInDefinitions::all());
        $renderer = new TemplateRenderer($registry, new OverrideRepository($connection), new MustacheLiteEngine());

        $label = static function (string $html): ?string {
            self::assertSame(substr_count($html, '<a '), substr_count($html, '</a>'), 'unbalanced <a>');
            self::assertSame(substr_count($html, '<div'), substr_count($html, '</div>'), 'unbalanced <div>');

            return preg_match('~class="btn">(.*?)</a>~s', $html, $m) === 1 ? trim($m[1]) : null;
        };

        foreach (['default', 'welcome'] as $key) {
            $url = ['action_url' => 'https://example.com'];
            self::assertSame('Open', $label($renderer->render($key, $url + ['action_text' => 'Open'])['html']));
            self::assertSame('Get Started', $label($renderer->render($key, $url)['html']));
            self::assertNull($label($renderer->render($key, [])['html']));
        }

        // The code's expiry belongs to the code: no code, no expiry line.
        $html = $renderer->render('default', ['expiry_minutes' => '15'])['html'];
        self::assertStringNotContainsString('will expire', $html);
    }
}
