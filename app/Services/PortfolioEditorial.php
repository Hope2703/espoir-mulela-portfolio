<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Certification;
use App\Models\Education;
use App\Models\Experience;
use App\Models\Project;
use App\Models\SiteSetting;
use App\Models\SkillCategory;
use App\Models\SocialLink;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Applies database/seeders/data/portfolio.json to the database.
 *
 * The file is the source of truth for the records it owns: projects (by content_key), journey entries
 * (by organization), skill categories, the Kadea activity and the editorial site settings. Running it again
 * updates those records in place. Content created from the admin (publications, other activities, messages,
 * uploaded media) is never touched, and existing slugs, media, portrait and contact details are preserved.
 */
class PortfolioEditorial
{
    /** Settings rewritten on every run; the others are only created when missing. */
    private const EDITORIAL_SETTINGS = ['name', 'location', 'introduction', 'professional_title', 'seo_title', 'seo_description', 'now_building', 'now_learning', 'now_open'];

    public function source(): array
    {
        return json_decode(file_get_contents(database_path('seeders/data/portfolio.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function activityAttributes(array $data): array
    {
        $education = array_column($data['education'], null, 'organization');

        return array_map(function (array $activity) use ($education): array {
            $course = $education[$activity['education_organization']];
            unset($activity['education_organization']);
            $activity['title'] = $course['title'];
            $activity['summary'] = $course['description'];
            Validator::make($activity, ['summary.fr' => 'required|string|max:1000', 'summary.en' => 'required|string|max:1000'])->validate();

            return $activity;
        }, $data['activities']);
    }

    /** Returns the number of records created or changed. */
    public function sync(): int
    {
        $data = $this->source();
        $activities = $this->activityAttributes($data);

        return DB::transaction(fn (): int => $this->syncProjects($data['projects'])
            + $this->syncJourney($data)
            + $this->syncActivities($activities)
            + $this->syncSkills($data['skills'])
            + $this->syncProfile($data), 3);
    }

    public function refresh(): int
    {
        return $this->sync();
    }

    private function syncProjects(array $projects): int
    {
        $changed = 0;
        foreach ($projects as $order => $p) {
            $links = collect($p['links'] ?? [])->filter(fn ($l) => ($l['enabled'] ?? true) && ! $p['confidential']);
            $status = $p['status'] ?? 'published';
            $fields = [
                'title' => $p['title'], 'excerpt' => $p['shortDescription'], 'description' => $p['description'], 'role' => $p['role'] ?? null,
                'context' => $p['context'], 'stage' => $p['stage'] ?? null, 'featured' => $p['featured'], 'confidential' => $p['confidential'],
                'sort_order' => $order, 'status' => $status, 'external_url' => $links->firstWhere('type', 'official')['url'] ?? null,
            ];
            $project = Project::withTrashed()->where('content_key', $p['id'])->first();
            if ($project?->trashed()) {
                continue;
            }
            if ($project) {
                if ($status === 'published' && ! $project->published_at) {
                    $fields['published_at'] = now();
                }
                $changed += $this->saveChanged($project, $fields, replace: true);

                continue;
            }

            $project = Project::create($fields + ['content_key' => $p['id'], 'slug' => ['fr' => $p['slug'], 'en' => $p['slug']],
                'published_at' => $status === 'published' ? now() : null]);
            $changed++;
            foreach ($p['confidential'] ? [] : $p['media'] as $i => $m) {
                $path = ltrim($m['src'], '/');
                Storage::disk('public')->put($path, file_get_contents(public_path($path)));
                $project->media()->create(['type' => $m['type'] ?? ($i === 0 ? 'cover' : ($p['id'] === 'maliyaflow' ? 'mobile' : 'desktop')), 'path' => $path,
                    'alt' => $m['alt'], 'width' => $m['width'], 'height' => $m['height'], 'sort_order' => $i]);
            }
        }

        return $changed;
    }

    private function syncJourney(array $data): int
    {
        $changed = 0;
        foreach (['experiences' => Experience::class, 'education' => Education::class, 'certifications' => Certification::class] as $key => $model) {
            foreach ($data[$key] as $i => $row) {
                if ($key === 'certifications') {
                    $row['description'] = $row['detail'];
                    $row['title'] = ['fr' => $row['title'], 'en' => $row['title']];
                    unset($row['detail']);
                }
                $matches = $model::where('organization', $row['organization'])->limit(2)->lockForUpdate()->get();
                if ($matches->count() > 1) {
                    throw new RuntimeException('Plusieurs entrées correspondent à '.$row['organization'].'.');
                }
                $record = $matches->first() ?? new $model(['organization' => $row['organization']]);
                $changed += $this->saveChanged($record, $row + ['sort_order' => $i], replace: true);
            }
        }

        return $changed;
    }

    private function syncActivities(array $activities): int
    {
        $changed = 0;
        foreach ($activities as $attributes) {
            $matches = Activity::withTrashed()->where('slug->fr', $attributes['slug']['fr'])
                ->orWhere('slug->en', $attributes['slug']['en'])->limit(2)->lockForUpdate()->get();
            if ($matches->count() > 1) {
                throw new RuntimeException('Les adresses FR et EN de la formation correspondent à des fiches différentes.');
            }
            $activity = $matches->first();
            if (! $activity) {
                Activity::create($attributes + ['published_at' => $attributes['status'] === 'published' ? now() : null]);
                $changed++;
            } elseif (! $activity->trashed()) {
                $changed += $this->saveChanged($activity, array_intersect_key($attributes, array_flip(['title', 'summary', 'description'])), replace: true);
            }
        }

        return $changed;
    }

    /** Categories and their tools follow the file exactly: entries missing from it are removed. */
    private function syncSkills(array $skills): int
    {
        $changed = 0;
        $kept = [];
        foreach ($skills as $i => $s) {
            $category = SkillCategory::where('title->fr', $s['title']['fr'])->lockForUpdate()->first() ?? new SkillCategory;
            $changed += $this->saveChanged($category, ['title' => $s['title'], 'description' => $s['description'], 'sort_order' => $i], replace: true);
            $kept[] = $category->id;
            $changed += $category->skills()->whereNotIn('name', $s['tools'])->delete();
            foreach ($s['tools'] as $j => $tool) {
                $skill = $category->skills()->firstOrNew(['name' => $tool]);
                $changed += $this->saveChanged($skill, ['sort_order' => $j]);
            }
        }
        foreach (SkillCategory::whereNotIn('id', $kept)->get() as $obsolete) {
            $obsolete->delete();
            $changed++;
        }

        return $changed;
    }

    private function syncProfile(array $data): int
    {
        foreach ($data['socialLinks'] as $i => $s) {
            SocialLink::firstOrCreate(['platform' => $s['name']], ['url' => $s['href'], 'sort_order' => $i]);
        }
        SocialLink::firstOrCreate(['platform' => 'Instagram'], ['url' => '', 'enabled' => false, 'sort_order' => 3]);

        $settings = $data['profile'];
        unset($settings['socials']);
        $settings['seo_description'] = $settings['introduction'];
        $changed = 0;
        foreach (self::EDITORIAL_SETTINGS as $key) {
            if (array_key_exists($key, $settings)) {
                $changed += $this->saveChanged(SiteSetting::firstOrNew(['key' => $key]), ['value' => $settings[$key]], replace: true);
            }
        }

        if (! SiteSetting::where('key', 'portrait')->exists()) {
            $portrait = $settings['portrait'];
            $path = ltrim($portrait['src'], '/');
            Storage::disk('public')->put($path, file_get_contents(public_path($path)));
            SiteSetting::create(['key' => 'portrait', 'value' => ['src' => '/storage/'.$path] + $portrait]);
            $changed++;
        }
        foreach (['email' => 'espoirmulela67@gmail.com', 'whatsapp' => '243853621283'] as $key => $value) {
            $changed += SiteSetting::firstOrCreate(['key' => $key], ['value' => $value])->wasRecentlyCreated ? 1 : 0;
        }

        return $changed;
    }

    /** Translated arrays are merged unless $replace, so a partial value never erases the other language. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }

    private function saveChanged(Model $record, array $fields, bool $replace = false): int
    {
        foreach ($fields as $field => $value) {
            $current = $record->getAttribute($field);
            $value = ! $replace && is_array($value) && is_array($current) ? array_replace($current, $value) : $value;
            // PostgreSQL JSONB reorders object keys, so compare JSON values regardless of key order.
            if (! $record->exists || self::canonical($value) !== self::canonical($current)) {
                $record->setAttribute($field, $value);
            }
        }
        if ($record->exists && ! $record->isDirty()) {
            return 0;
        }

        $record->save();

        return 1;
    }
}
