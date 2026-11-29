<?php
// This file is part of the Moodle plugin mod_mathetrainer.

namespace mod_mathetrainer;

use mod_mathetrainer\bloom\package_builder;
use mod_mathetrainer\bloom\project_file;
use mod_mathetrainer\local\numberline_svg;

/**
 * Tests for the Bloom project file and the number line description.
 *
 * The format was checked by importing generated files into Bloom; these tests keep the
 * properties that import relied on.
 *
 * @package    mod_mathetrainer
 * @covers     \mod_mathetrainer\bloom\project_file
 * @covers     \mod_mathetrainer\local\numberline_svg
 * @license    MIT
 */
final class bloom_project_file_test extends \basic_testcase {
    /**
     * Package with number lines, multiple choice and input slides.
     *
     * @return array
     */
    private function package(): array {
        $builder = new package_builder(static fn(string $key, $a = null): string =>
            $a === null ? $key : $key . ':' . (is_scalar($a) ? $a : json_encode($a)));
        return $builder->build(['integer_numberline', 'rational_addition', 'sign_error_analysis'], 9, 6102);
    }

    /**
     * Manifest and document have the shape Bloom's import expects.
     */
    public function test_manifest(): void {
        $built = project_file::build($this->package(), 1795939200);
        $manifest = $built['manifest'];
        $this->assertSame('bloom-projektdatei', $manifest['format']);
        $this->assertSame(1, $manifest['version']);
        $this->assertSame('2026-11-29T08:00:00.000Z', $manifest['exportedAt']);
        $this->assertSame('draft', $manifest['project']['status']);
        $this->assertSame('kursbaukasten/0.5', $manifest['document']['schema']);
        $this->assertMatchesRegularExpression('/^mathetrainer-[0-9a-f]{12}$/', $manifest['document']['settings']['id']);
        $this->assertSame('pflicht', $manifest['document']['settings']['concept']['audience']['motivation']);

        $slides = $manifest['document']['slides'];
        $this->assertCount(11, $slides);
        $ids = array_column($slides, 'id');
        $this->assertSame(count($ids), count(array_unique($ids)), 'Slide ids are unique.');
        foreach ($slides as $slide) {
            foreach (['options', 'points', 'boxes'] as $field) {
                foreach ($slide[$field] ?? [] as $item) {
                    $this->assertNotEmpty($item['id'], "$field items need an id");
                }
            }
        }
    }

    /**
     * Images become media entries; slides reference them by id, alt texts are carried over.
     */
    public function test_media(): void {
        $built = project_file::build($this->package());
        $media = $built['manifest']['media'];
        $this->assertCount(3, $media);
        $byid = array_column($media, null, 'id');
        foreach ($built['manifest']['document']['slides'] as $slide) {
            if (!isset($slide['image'])) {
                continue;
            }
            $id = $slide['image']['media'];
            $this->assertMatchesRegularExpression('/^img-[0-9a-f]{12}$/', $id);
            $this->assertArrayHasKey($id, $byid);
            $this->assertSame($slide['image']['alt'], $byid[$id]['alt']);
            $this->assertStringContainsString('numberline_description', $byid[$id]['alt']);
        }
        foreach ($media as $entry) {
            // Bloom accepts only media/<name>.<ext> entries.
            $this->assertMatchesRegularExpression('#^media/\d{3}\.svg$#', $entry['file']);
            $this->assertStringStartsWith('<svg', $built['files'][$entry['file']]);
            $this->assertStringNotContainsString('currentColor', $built['files'][$entry['file']]);
        }
    }

    /**
     * Every media id belongs to exactly one file with matching content, also when a number line
     * repeats within a package (found with Bloom's import check: two images shared one file).
     */
    public function test_media_ids_match_content_with_repeated_images(): void {
        $builder = new package_builder(static fn(string $key, $a = null): string =>
            $a === null ? $key : $key . ':' . (is_scalar($a) ? $a : json_encode($a)));
        $repeated = false;
        for ($seed = 1; $seed <= 40; $seed++) {
            $package = $builder->build(['fraction_numberline'], 30, $seed);
            $contents = array_column($package['assets'], 'content');
            $repeated = $repeated || count($contents) !== count(array_unique($contents));
            $built = project_file::build($package);
            $files = array_column($built['manifest']['media'], 'file');
            $this->assertSame(count($files), count(array_unique($files)), "seed $seed: one file per medium");
            $this->assertCount(count(array_unique($contents)), $built['manifest']['media']);
            $byid = array_column($built['manifest']['media'], null, 'id');
            foreach ($built['manifest']['document']['slides'] as $slide) {
                if (isset($slide['image'])) {
                    $content = $built['files'][$byid[$slide['image']['media']]['file']];
                    $this->assertSame($slide['image']['media'], 'img-' . substr(sha1($content), 0, 12));
                }
            }
        }
        $this->assertTrue($repeated, 'The test data contains repeated number lines.');
    }

    /**
     * The ZIP contains exactly the manifest and the media files.
     */
    public function test_write(): void {
        $target = tempnam(sys_get_temp_dir(), 'mt') . '.zip';
        project_file::write($this->package(), $target);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($target) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        sort($names);
        $this->assertSame(['bloom-projekt.json', 'media/001.svg', 'media/002.svg', 'media/003.svg'], $names);
        $manifest = json_decode($zip->getFromName('bloom-projekt.json'), true);
        $this->assertSame('bloom-projektdatei', $manifest['format']);
        $zip->close();
        unlink($target);
    }

    /**
     * The number line description names ticks, labels and the marked tick.
     */
    public function test_numberline_description(): void {
        $line = ['divisions' => 10, 'labels' => [5 => '0', 4 => "\u{2212}2"], 'marked' => 3];
        $text = numberline_svg::describe($line, static fn(string $key, $a = null): string =>
            $key . json_encode($a, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('"ticks":11', $text);
        $this->assertStringContainsString('"marked":3', $text);
        $this->assertStringContainsString('minus 2', $text);
    }
}
