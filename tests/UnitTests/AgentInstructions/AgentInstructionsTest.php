<?php

declare(strict_types=1);

namespace Locastic\Loggastic\Tests\UnitTests\AgentInstructions;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Checks the files for coding agents: the Symfony AI Mate extension section in composer.json,
 * the instructions file, the skill, and the rules in context7.json.
 *
 * @coversNothing
 */
final class AgentInstructionsTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';
    private const SKILL = 'loggastic';

    public function testComposerDeclaresOnlyTheInstructionsAndTheSkills(): void
    {
        $composer = $this->readJson('composer.json');

        // No "scan-dirs" and no "includes": the package ships no Mate tools, so it needs no symfony/ai-mate classes.
        self::assertSame(
            ['instructions' => 'INSTRUCTIONS.md', 'skills' => ['skills']],
            $composer['extra']['ai-mate'] ?? null,
        );
        self::assertArrayNotHasKey('symfony/ai-mate', $composer['require'] ?? []);
        self::assertArrayNotHasKey('symfony/ai-mate', $composer['require-dev'] ?? []);
    }

    public function testTheInstructionsFileExists(): void
    {
        self::assertFileExists(self::ROOT.'/INSTRUCTIONS.md');
        self::assertNotSame('', trim($this->read('INSTRUCTIONS.md')));
    }

    public function testTheSkillsFolderHoldsOnlyTheLoggasticSkill(): void
    {
        $skills = array_values(array_diff(scandir(self::ROOT.'/skills') ?: [], ['.', '..']));

        self::assertSame([self::SKILL], $skills);
        self::assertFileExists(self::ROOT.'/skills/'.self::SKILL.'/SKILL.md');
    }

    public function testTheSkillHeaderFollowsTheAgentSkillsFormat(): void
    {
        $header = $this->readSkillHeader();

        self::assertSame(self::SKILL, $header['name'] ?? null, 'The name must be the same as the folder name.');
        self::assertMatchesRegularExpression('/^[a-z0-9]+(-[a-z0-9]+)*$/', $header['name']);
        self::assertLessThanOrEqual(64, \strlen($header['name']));

        self::assertIsString($header['description'] ?? null);
        self::assertNotSame('', trim($header['description']));
        self::assertLessThanOrEqual(1024, mb_strlen($header['description']));
        self::assertStringNotContainsString('<', $header['description']);
        self::assertStringNotContainsString('>', $header['description']);
    }

    public function testTheSkillLinksStayInTheSkillFolder(): void
    {
        $skillDir = realpath(self::ROOT.'/skills/'.self::SKILL);
        self::assertIsString($skillDir);

        // Mate copies only the skill folder, so a relative link must point to a file in that folder.
        preg_match_all('/\[[^\]]*\]\(([^)\s]+)[^)]*\)/', $this->read('skills/'.self::SKILL.'/SKILL.md'), $matches);

        foreach ($matches[1] as $target) {
            if (preg_match('#^(https?:|mailto:|\#)#', $target)) {
                continue;
            }

            $path = realpath($skillDir.'/'.explode('#', $target)[0]);

            self::assertIsString($path, sprintf('The link target "%s" does not exist.', $target));
            self::assertStringStartsWith($skillDir.\DIRECTORY_SEPARATOR, $path, sprintf('The link target "%s" is outside the skill folder.', $target));
        }
    }

    public function testTheSkillLinksToReadmeSectionsThatExist(): void
    {
        preg_match_all('#\(https://github\.com/Locastic/Loggastic/blob/master/README\.md\#([^)]+)\)#', $this->read('skills/'.self::SKILL.'/SKILL.md'), $matches);
        self::assertNotEmpty($matches[1]);

        $anchors = $this->readReadmeAnchors();

        foreach ($matches[1] as $anchor) {
            self::assertContains($anchor, $anchors, sprintf('README.md has no heading for the anchor "%s".', $anchor));
        }
    }

    /**
     * @dataProvider provideKeyRules
     */
    public function testTheSkillTheInstructionsAndContext7GiveTheSameKeyRule(string $text): void
    {
        // Markdown code marks are left out, because context7.json rules are plain text.
        $normalize = static fn (string $content): string => str_replace('`', '', $content);
        $context7Rules = implode("\n", $this->readJson('context7.json')['rules']);

        self::assertStringContainsString($text, $normalize($this->read('skills/'.self::SKILL.'/SKILL.md')), 'Missing in the skill.');
        self::assertStringContainsString($text, $normalize($this->read('INSTRUCTIONS.md')), 'Missing in INSTRUCTIONS.md.');
        self::assertStringContainsString($text, $normalize($context7Rules), 'Missing in the context7.json rules.');
    }

    public static function provideKeyRules(): iterable
    {
        yield 'the Loggable attribute' => ['#[Loggable(groups:'];
        yield 'the correct Groups import' => ['Symfony\Component\Serializer\Attribute'];
        yield 'the wrong Groups import' => ['Symfony\Component\Serializer\Annotation'];
        yield 'the storage option' => ['locastic_loggastic.storage'];
        yield 'the storage command' => ['locastic:activity-logs:create-loggable-indexes'];
        yield 'the populate command' => ['locastic:activity-logs:populate-current-data-trackers'];
        yield 'the provider service' => ['ActivityLogProviderInterface'];
        yield 'the provider service with filters' => ['FilterableActivityLogProviderInterface'];
        yield 'the filter object' => ['ActivityLogFilter'];
        yield 'the previous values' => ['previousValues'];
        yield 'the current values' => ['currentValues'];
        yield 'the user group' => ['activity_log serialization group'];
    }

    /**
     * Returns the GitHub anchors of the README headings, in "#" style and in underline style.
     *
     * @return list<string>
     */
    private function readReadmeAnchors(): array
    {
        $lines = explode("\n", $this->read('README.md'));
        $headings = [];
        $inCode = false;

        foreach ($lines as $index => $line) {
            if (str_starts_with($line, '```')) {
                $inCode = !$inCode;

                continue;
            }

            if ($inCode) {
                continue;
            }

            if (preg_match('/^#{1,6} (.+)$/', $line, $matches)) {
                $headings[] = $matches[1];
            } elseif ('' !== trim($line) && preg_match('/^(-{3,}|={3,})$/', $lines[$index + 1] ?? '')) {
                $headings[] = $line;
            }
        }

        return array_map(
            static fn (string $heading): string => str_replace(' ', '-', preg_replace('/[^a-z0-9 _-]/', '', strtolower(trim($heading)))),
            $headings,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function readSkillHeader(): array
    {
        $content = $this->read('skills/'.self::SKILL.'/SKILL.md');

        self::assertMatchesRegularExpression('/\A---\n(.+?)\n---\n/s', $content, 'The skill must start with a YAML header.');
        preg_match('/\A---\n(.+?)\n---\n/s', $content, $matches);

        $header = Yaml::parse($matches[1]);
        self::assertIsArray($header);

        return $header;
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $file): array
    {
        return json_decode($this->read($file), true, 512, \JSON_THROW_ON_ERROR);
    }

    private function read(string $file): string
    {
        $content = @file_get_contents(self::ROOT.'/'.$file);
        self::assertIsString($content, sprintf('Cannot read "%s".', $file));

        return $content;
    }
}
