<?php

namespace App\Services\Render;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/** Runs one of the scripts in tools/render and puts its pictures on the site. */
class Blender
{
    /**
     * @param  string  $kind  apartment or building: the name of the scripts
     * @param  string  $folder  where the files go on the public disk
     * @param  list<string>  $arguments  what to make and how well
     * @return ?string the error, or null when everything is ready
     */
    public function make(string $kind, array $source, string $folder, array $arguments): ?string
    {
        $work = storage_path('app/private/renders/'.basename($folder).'-'.implode('-', $arguments));
        File::ensureDirectoryExists($work);
        File::cleanDirectory($work);
        File::put("$work/source.json", json_encode($source));

        $steps = [
            [config('render.node'), base_path("tools/render/$kind.mjs"), "$work/source.json", "$work/scene.json"],
            [config('render.blender'), '-b', '--factory-startup', '--python-exit-code', '1', '--python', base_path("tools/render/$kind.py"), '--', "$work/scene.json", "$work/out", ...$arguments],
        ];
        foreach ($steps as $step) {
            $result = Process::forever()->run($step);
            if ($result->failed()) {
                return mb_substr($result->errorOutput() ?: $result->output(), -1500);
            }
        }

        // Files appear on the site only when all of them are ready.
        foreach (File::files("$work/out") as $file) {
            Storage::disk('public')->putFileAs($folder, $file->getPathname(), $file->getFilename());
        }
        File::deleteDirectory($work);

        return null;
    }
}
