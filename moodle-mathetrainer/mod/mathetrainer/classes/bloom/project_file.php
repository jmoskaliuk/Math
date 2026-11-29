<?php
// This file is part of the Moodle plugin mod_mathetrainer.

/**
 * Writes a package as a Bloom project file, which teachers import in Bloom with
 * "Projekt importieren" – no interface or account linking needed.
 *
 * Format (as written by Bloom's own "Projektdatei" export): a ZIP with
 *  - `bloom-projekt.json`: `{ format: "bloom-projektdatei", version: 1, exportedAt, project,
 *    document, media }`, the document in `kursbaukasten/0.5` (Bloom lifts it to 1.0 on import)
 *  - `media/001.svg` …: the images, referenced from the slides by their media id
 *
 * @package    mod_mathetrainer
 * @license    MIT
 */

declare(strict_types=1);

namespace mod_mathetrainer\bloom;

/**
 * Converts a package from {@see package_builder} into a Bloom project file.
 */
final class project_file {
    /** @var string Format identifier of Bloom project files */
    public const FORMAT = 'bloom-projektdatei';

    /** @var int Project file version with a document in kursbaukasten/0.5 */
    public const VERSION = 1;

    /** @var string Name of the manifest inside the ZIP */
    public const MANIFEST = 'bloom-projekt.json';

    /** @var string Course document schema */
    public const SCHEMA = 'kursbaukasten/0.5';

    /**
     * Builds the manifest (document and media list) and the media files.
     *
     * @param array $package package from package_builder::build()
     * @param int|null $now timestamp for exportedAt (for tests)
     * @return array{manifest: array, files: array<string, string>} files: ZIP path => content
     */
    public static function build(array $package, ?int $now = null): array {
        $now = $now ?? time();
        $files = [];
        $media = [];
        $mediaids = [];

        // Images: one media entry per asset, the id is derived from the content (stable, valid for Bloom).
        foreach ($package['assets'] as $key => $asset) {
            $content = (string)$asset['content'];
            $id = 'img-' . substr(sha1($content), 0, 12);
            $mediaids[$key] = $id;
            if (isset($media[$id])) {
                // Same image in two exercises (same number line): store it once.
                continue;
            }
            $file = sprintf('media/%03d.svg', count($files) + 1);
            $files[$file] = $content;
            $media[$id] = [
                'id' => $id,
                'file' => $file,
                'mime' => 'image/svg+xml',
                'name' => $key . '.svg',
                'alt' => '',
                'decorative' => false,
            ];
        }

        $slides = [];
        foreach (array_values($package['slides']) as $n => $slide) {
            $slide = ['id' => sprintf('s-mt%02d', $n + 1)] + $slide;
            if (isset($slide['image']['media']) && str_starts_with((string)$slide['image']['media'], 'asset:')) {
                $key = substr((string)$slide['image']['media'], 6);
                $id = $mediaids[$key] ?? null;
                if ($id === null) {
                    unset($slide['image']);
                } else {
                    $slide['image']['media'] = $id;
                    // The alternative text belongs to the medium as well (Bloom shows it in the media list).
                    $media[$id]['alt'] = (string)($slide['image']['alt'] ?? '');
                }
            }
            $slides[] = self::with_item_ids($slide);
        }

        $seed = (int)($package['source']['seed'] ?? 0);
        $title = (string)$package['project']['title'];
        $document = [
            'schema' => self::SCHEMA,
            'settings' => [
                'id' => 'mathetrainer-' . substr(sha1($title . '|' . $seed . '|' . json_encode($package['source'])), 0, 12),
                'title' => $title,
                'lang' => 'de',
                'passScore' => 70,
                'version' => 0,
                'history' => [],
                'fixedNav' => true,
                'concept' => self::concept($package['concept']),
            ],
            'slides' => $slides,
        ];

        $manifest = [
            'format' => self::FORMAT,
            'version' => self::VERSION,
            'exportedAt' => gmdate('Y-m-d\TH:i:s.000\Z', $now),
            'project' => [
                'title' => $title,
                'description' => (string)$package['project']['description'],
                'status' => 'draft',
                'revision' => 1,
            ],
            'document' => $document,
            'media' => array_values($media),
        ];

        return ['manifest' => $manifest, 'files' => $files];
    }

    /**
     * Writes the project file (ZIP) to a path.
     *
     * @param array $package package from package_builder::build()
     * @param string $target path of the ZIP file to create
     * @param int|null $now timestamp for exportedAt (for tests)
     * @return void
     */
    public static function write(array $package, string $target, ?int $now = null): void {
        $built = self::build($package, $now);
        $zip = new \ZipArchive();
        if ($zip->open($target, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \coding_exception('Cannot create Bloom project file: ' . $target);
        }
        foreach ($built['files'] as $name => $content) {
            $zip->addFromString($name, $content);
        }
        // Bloom writes the manifest last; the import does not depend on the order.
        $zip->addFromString(
            self::MANIFEST,
            json_encode($built['manifest'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
        if (!$zip->close()) {
            throw new \coding_exception('Cannot write Bloom project file: ' . $target);
        }
    }

    /**
     * Concept in the shape of Bloom's ConceptSchema (audience fields Bloom expects).
     *
     * @param array $concept concept from the package
     * @return array
     */
    private static function concept(array $concept): array {
        $audience = (array)($concept['audience'] ?? []);
        return [
            'audience' => [
                'roles' => '',
                'age' => (string)($audience['age'] ?? ''),
                'prior' => (string)($audience['prior'] ?? ''),
                'motivation' => 'pflicht',
                'motivationText' => '',
                'context' => (string)($audience['context'] ?? 'Schule'),
                'description' => (string)($audience['description'] ?? ''),
            ],
            'goals' => array_values((array)($concept['goals'] ?? [])),
            'keyPoints' => array_values((array)($concept['keyPoints'] ?? [])),
            'tone' => (string)($concept['tone'] ?? 'locker'),
            'address' => (string)($concept['address'] ?? 'du'),
            'notes' => (string)($concept['notes'] ?? ''),
            'workflow' => 'staged',
        ];
    }

    /**
     * Adds the ids Bloom expects on list items (options, points, boxes); MCP adds them itself,
     * a project file must carry them.
     *
     * @param array $slide slide with an id
     * @return array
     */
    private static function with_item_ids(array $slide): array {
        foreach (['options' => 'o', 'points' => 'p', 'boxes' => 'b'] as $field => $prefix) {
            if (empty($slide[$field]) || !is_array($slide[$field])) {
                continue;
            }
            foreach ($slide[$field] as $i => $item) {
                if (is_array($item) && empty($item['id'])) {
                    $slide[$field][$i] = ['id' => $prefix . '-' . substr($slide['id'], 2) . '-' . ($i + 1)] + $item;
                }
            }
        }
        return $slide;
    }
}
