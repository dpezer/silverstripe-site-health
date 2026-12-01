<?php

namespace Dpws\SiteHealth\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Dpws\SiteHealth\Info\InfoField;
use Dpws\SiteHealth\Info\InfoFormatter;
use Dpws\SiteHealth\Info\InfoSection;
use PHPUnit\Framework\TestCase;

class InfoFormatterTest extends TestCase
{
    /**
     * @return array<string, InfoSection>
     */
    private function sections(): array
    {
        return [
            'server' => new InfoSection('server', 'Server', [
                'php_version' => new InfoField('PHP version', '8.3.30'),
                'host' => new InfoField('Host', 'secret.example.com', true),
                'https' => new InfoField('HTTPS', true),
                'opcache' => new InfoField('OPcache', false),
                'memory' => new InfoField('Memory', '256M', false, 268435456),
                'empty' => new InfoField('Empty', ''),
                'zero' => new InfoField('Zero', 0),
            ]),
            'packages' => new InfoSection('packages', 'Packages', [
                'a/one' => new InfoField('a/one', '1.0.0'),
                'b/two' => new InfoField('b/two', '2.0.0'),
            ], '', true),
            'private-only' => new InfoSection('private-only', 'Private only', [
                'path' => new InfoField('Path', '/var/www', true),
            ]),
            'lists' => new InfoSection('lists', 'Lists', [
                'ini' => new InfoField('ini', ['memory_limit' => '256M', 'display_errors' => false]),
                'none' => new InfoField('none', []),
            ]),
        ];
    }

    public function testTextExportIsAFencedBlockOfSectionsAndFields(): void
    {
        $text = InfoFormatter::toText($this->sections());

        $this->assertStringStartsWith("```\n### server ###\n\nphp_version: 8.3.30\n", $text);
        $this->assertStringEndsWith("\n```", $text);
    }

    public function testPrivateFieldsAndSectionsWithNothingToExportAreLeftOut(): void
    {
        $text = InfoFormatter::toText($this->sections());

        $this->assertStringNotContainsString('secret.example.com', $text);
        $this->assertStringNotContainsString('host:', $text);
        $this->assertStringNotContainsString('/var/www', $text);
        $this->assertStringNotContainsString(
            'private-only',
            $text,
            'a section whose fields are all private disappears'
        );
    }

    public function testValuesAreWrittenTheWayWordPressWritesThem(): void
    {
        $text = InfoFormatter::toText($this->sections());

        $this->assertStringContainsString("https: true\n", $text);
        $this->assertStringContainsString("opcache: false\n", $text);
        $this->assertStringContainsString("empty: undefined\n", $text);
        $this->assertStringContainsString("zero: 0\n", $text, 'zero is a value, not an empty one');
        $this->assertStringContainsString("memory: 268435456\n", $text, 'the debug value replaces the displayed one');
        $this->assertStringContainsString("ini: \n\tmemory_limit: 256M\n\tdisplay_errors: false\n", $text);
        $this->assertStringContainsString("none: undefined\n", $text);
    }

    public function testSectionsThatShowACountSayHowManyFieldsAreExported(): void
    {
        $text = InfoFormatter::toText($this->sections());

        $this->assertStringContainsString("### packages (2) ###\n", $text);
        $this->assertStringContainsString("### server ###\n", $text);
    }

    public function testJsonExportHasTheSameContentWithoutPrivateFields(): void
    {
        $at = new DateTimeImmutable('2026-12-01 20:00:00', new DateTimeZone('UTC'));

        $data = InfoFormatter::toArray($this->sections(), $at);

        $this->assertSame('2026-12-01T20:00:00+00:00', $data['generated_at']);
        $this->assertSame(['server', 'packages', 'lists'], array_keys($data['sections']));
        $this->assertSame('Server', $data['sections']['server']['label']);
        $this->assertSame('8.3.30', $data['sections']['server']['fields']['php_version']);
        $this->assertSame(268435456, $data['sections']['server']['fields']['memory']);
        $this->assertArrayNotHasKey('host', $data['sections']['server']['fields']);
        $this->assertTrue($data['sections']['server']['fields']['https']);
    }

    public function testJsonIsValidAndKeepsSlashesAndUnicodeReadable(): void
    {
        $sections = ['s' => new InfoSection('s', 'S', ['a' => new InfoField('A', 'a/b č')])];

        $json = InfoFormatter::toJson($sections);

        $this->assertSame('a/b č', json_decode($json, true)['sections']['s']['fields']['a']);
        $this->assertStringContainsString('a/b č', $json);
    }

    public function testAnEmptyReportStillProducesAValidDocument(): void
    {
        $this->assertSame("```\n```", InfoFormatter::toText([]));
        $this->assertSame([], InfoFormatter::toArray([])['sections']);
    }
}
