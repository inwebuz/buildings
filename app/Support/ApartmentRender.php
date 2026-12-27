<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/**
 * Photos and the lit 3D model of an apartment, made in advance by `renders:apartments`.
 * The folder name comes from the plan, so after a change of the plan old pictures are no longer shown.
 */
final class ApartmentRender
{
    /** The order of the photos on the page. */
    private const ROOMS = ['living', 'kitchen_living', 'kitchen', 'bedroom', 'kids', 'bath'];

    /** The part of a shape that pictures depend on. */
    public static function source(array $shape): array
    {
        return [
            ...Arr::only($shape, ['polygon', 'outline', 'openings']),
            'rooms' => array_map(fn (array $room): array => Arr::only($room, ['kind', 'polygon']), $shape['rooms']),
        ];
    }

    public static function folder(array $shape): string
    {
        return 'renders/apartments/'.substr(sha1(json_encode(self::source($shape))), 0, 12);
    }

    /** @return array{model: ?array, photos: list<array{kind: string, url: string, small: string}>} */
    public static function find(array $shape): array
    {
        $disk = Storage::disk('public');
        $folder = self::folder($shape);
        $files = array_flip(array_map('basename', $disk->files($folder)));
        $url = fn (string $file): string => '/storage/'.$folder.'/'.$file.'?v='.$disk->lastModified($folder.'/'.$file);

        $photos = [];
        foreach (self::ROOMS as $kind) {
            foreach (['', '2', '3', '4'] as $number) {
                if (isset($files[$kind.$number.'.webp'], $files[$kind.$number.'-small.webp'])) {
                    $photos[] = ['kind' => $kind, 'url' => $url($kind.$number.'.webp'), 'small' => $url($kind.$number.'-small.webp')];
                }
            }
        }

        return ['model' => isset($files['model.glb'], $files['model.json']) ? [
            ...json_decode($disk->get($folder.'/model.json'), true),
            ...collect(['model' => 'model.glb', 'shell' => 'shell.webp', 'furniture' => 'furniture.webp', 'shadow' => 'shadow.png'])->map($url)->all(),
        ] : null, 'photos' => $photos];
    }
}
