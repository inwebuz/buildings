<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/**
 * Photos and the lit 3D model of the buildings, made in advance by `renders:projects`.
 * The folder name comes from the plans and positions, so after a change of them old pictures are no longer shown.
 */
final class ProjectRender
{
    private const PHOTOS = ['day', 'air', 'evening'];

    /** The part of a scene that pictures depend on. A new name of a block changes nothing. */
    public static function source(array $scene): array
    {
        return [
            'plans' => array_map(fn (array $plan): array => [
                'outline' => $plan['outline'],
                'units' => array_map(fn (array $unit): array => Arr::only($unit, ['polygon', 'windows']), $plan['units']),
                'common' => array_map(fn (array $shape): array => Arr::only($shape, 'polygon'), $plan['common'] ?? []),
            ], $scene['plans']),
            'blocks' => array_map(fn (array $block): array => Arr::except($block, 'name'), $scene['blocks']),
        ];
    }

    public static function folder(array $scene): string
    {
        return 'renders/projects/'.substr(sha1(json_encode(self::source($scene))), 0, 12);
    }

    /** @return array{model: ?array, photos: list<array{kind: string, url: string, small: string}>} */
    public static function find(array $scene): array
    {
        $disk = Storage::disk('public');
        $folder = self::folder($scene);
        $files = array_flip(array_map('basename', $disk->files($folder)));
        $url = fn (string $file): string => '/storage/'.$folder.'/'.$file.'?v='.$disk->lastModified($folder.'/'.$file);
        $picture = fn (string $name): ?array => isset($files["$name.webp"], $files["$name-small.webp"])
            ? ['url' => $url("$name.webp"), 'small' => $url("$name-small.webp")] : null;

        $photos = [];
        foreach (self::PHOTOS as $kind) {
            if ($found = $picture($kind)) {
                $photos[] = ['kind' => $kind, ...$found];
            }
        }

        $model = null;
        if (isset($files['model.glb'], $files['model.json'])) {
            $info = json_decode($disk->get($folder.'/model.json'), true);
            $textures = collect([...array_column($info['modules'], 'key'), 'site', 'sky'])->mapWithKeys(fn (string $name): array => [$name => $picture($name)]);
            // A model with a missing picture would be white, the simple one is better.
            $model = $textures->contains(null) ? null : [...$info, 'model' => $url('model.glb'), 'textures' => $textures->all()];
        }

        return ['model' => $model, 'photos' => $photos];
    }
}
