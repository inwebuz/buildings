<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Render\Blender;
use App\Support\ProjectRender;
use App\Support\ProjectScene;
use Illuminate\Console\Command;

class RenderProjects extends Command
{
    protected $signature = 'renders:projects
        {project?* : Адреса (slug) проектов; без них берутся все}
        {--force : Сделать заново}
        {--only= : photos, evening или model}
        {--quality=0.7 : От 0.1 (черновик) до 1}';

    protected $description = 'Делает фото домов и 3D-макет проекта с рассчитанным светом (нужен Blender)';

    public function handle(Blender $blender): int
    {
        $projects = Project::query()->with('blocks.floors')->when($this->argument('project'), fn ($query, array $slugs) => $query->whereIn('slug', $slugs))->get();
        $quality = (string) (float) $this->option('quality');
        $failed = 0;

        foreach ($projects as $project) {
            $scene = ProjectScene::data($project);
            if (! collect($scene['blocks'])->flatMap(fn (array $block): array => $block['floors'])->contains(fn (array $floor): bool => $floor['number'] > 0)) {
                $this->line("$project->slug: нет этажей, пропущен");

                continue;
            }
            $folder = ProjectRender::folder($scene);
            $found = ProjectRender::find($scene);
            $kinds = array_column($found['photos'], 'kind');
            $jobs = [
                'model' => [(bool) $found['model'], ['model', $quality]],
                'photos' => [in_array('day', $kinds) && in_array('air', $kinds), ['photos', $quality]],
                'evening' => [in_array('evening', $kinds), ['photos', $quality, 'evening']],
            ];
            foreach ($jobs as $name => [$isReady, $arguments]) {
                if (($isReady && ! $this->option('force')) || ($this->option('only') && $this->option('only') !== $name)) {
                    continue;
                }
                $this->line("$project->slug: $name → $folder");
                if ($error = $blender->make('building', ProjectRender::source($scene), $folder, $arguments)) {
                    $this->error($error);
                    $failed++;
                }
            }
        }
        $this->info("Проектов: {$projects->count()}, ошибок: $failed");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
