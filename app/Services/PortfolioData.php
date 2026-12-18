<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Certification;
use App\Models\Education;
use App\Models\Experience;
use App\Models\Project;
use App\Models\Publication;
use App\Models\SiteSetting;
use App\Models\SkillCategory;
use App\Models\SocialLink;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PortfolioData
{
    public function profile(): array
    {
        $settings = SiteSetting::pluck('value', 'key')->all();
        $settings['navigationName'] = implode(' ', array_slice(explode(' ', $settings['name'] ?? ''), 0, 2));
        $settings['location_short'] = $settings['location'] ?? ['fr' => '', 'en' => ''];
        $settings['hero_title'] = [];
        foreach (['fr', 'en'] as $locale) {
            $parts = array_map('trim', explode('/', $settings['professional_title'][$locale] ?? '', 2));
            $second = preg_split('/\s+/u', ucfirst($parts[1] ?? ''), 2);
            $settings['hero_title'][$locale] = rtrim($parts[0], '.').".\n".implode("\n", $second).($parts[1] ?? '' ? '.' : '');
        }
        $settings['journeyNotes'] = Education::orderByDesc('current')->orderBy('sort_order')->limit(1)->get()->map(fn ($e) => ['label' => $this->noteLabel('Formation', 'Education', $e->organization), 'title' => $e->title, 'description' => $e->description, 'current' => $e->current])->concat(Experience::orderByDesc('current')->orderBy('sort_order')->limit(2)->get()->map(fn ($e) => ['label' => $this->noteLabel('Expérience', 'Experience', $e->organization), 'title' => $e->role, 'description' => $this->experience($e)['description'], 'current' => $e->current]))->all();
        $settings['socials'] = SocialLink::where('enabled', true)->orderBy('sort_order')->get()->map(fn ($s) => ['name' => $s->platform, 'label' => match ($s->platform) {
            'Email' => strtok((string) preg_replace('/^mailto:/i', '', $s->url), '?'),
            'WhatsApp' => '+'.preg_replace('/\D/', '', (string) parse_url($s->url, PHP_URL_PATH)), default => $s->platform
        }, 'href' => $s->url])->all();

        return $settings;
    }

    /** Home journey notes name the organization so each role keeps its context. */
    private function noteLabel(string $fr, string $en, ?string $organization): array
    {
        $suffix = filled($organization) ? ' · '.$organization : '';

        return ['fr' => $fr.$suffix, 'en' => $en.$suffix];
    }

    public function confidentialProjectCopy(Project $project, string $locale): array
    {
        if ($project->isInstitutional()) {
            return __('confidential.institutional_project', [], $locale);
        }

        $description = __('portfolio.confidential_project_description', [], $locale);

        return ['title' => __('portfolio.confidential_project_title', [], $locale), 'subtitle' => $description, 'description' => $description];
    }

    public function project(Project $p, bool $detail = true): array
    {
        $empty = ['fr' => '', 'en' => ''];

        if ($p->hasConfidentialDetails()) {
            $title = $subtitle = $description = [];
            foreach (['fr', 'en'] as $locale) {
                $copy = $this->confidentialProjectCopy($p, $locale);
                $title[$locale] = $copy['title'];
                $subtitle[$locale] = $copy['subtitle'];
                $description[$locale] = $copy['description'];
            }

            return $this->withoutBody(['id' => 'confidential-'.$p->id, 'slug' => $p->translated('slug'), 'slugs' => $p->slug,
                'title' => $title, 'shortDescription' => $subtitle, 'description' => $description,
                'context' => $empty, 'role' => null, 'html' => ['fr' => $this->markdown($description['fr']), 'en' => $this->markdown($description['en'])],
                'featured' => $p->featured, 'confidential' => true, 'stage' => null, 'media' => [], 'links' => []], $detail);
        }

        return $this->withoutBody(['id' => $p->content_key ?? (string) $p->id, 'databaseId' => $p->id, 'slug' => $p->translated('slug'), 'slugs' => $p->slug,
            'title' => $p->title, 'shortDescription' => $p->excerpt ?? $empty, 'description' => $p->description ?? $empty,
            'context' => $p->context ?? $empty, 'role' => $p->role, 'html' => ['fr' => $this->markdown($p->description['fr'] ?? ''), 'en' => $this->markdown($p->description['en'] ?? '')], 'featured' => $p->featured, 'confidential' => $p->confidential, 'stage' => $p->stage,
            'media' => $p->media->map(fn ($m) => ['src' => Storage::url($m->path), 'alt' => $m->alt, 'width' => $m->width, 'height' => $m->height, 'kind' => 'screenshot'])->values()->all(),
            'links' => array_values(array_filter([
                $p->external_url ? ['type' => 'official', 'url' => $p->external_url] : null,
            ]))], $detail);
    }

    public function projects(): array
    {
        return Project::published()->with('media')->orderBy('sort_order')->orderBy('id')->get()->map(fn ($p) => $this->project($p, false))->all();
    }

    public function journey(): array
    {
        return ['experiences' => Experience::orderBy('sort_order')->get()->map(fn ($e) => $this->experience($e))->all(), 'education' => Education::orderBy('sort_order')->get()->toArray(),
            'certifications' => Certification::orderBy('sort_order')->get()->map(fn ($c) => ['organization' => $c->organization, 'title' => $c->translated('title'), 'detail' => $c->description])->all(),
            'skills' => SkillCategory::with(['skills' => fn ($q) => $q->where('visible', true)->orderBy('sort_order')])->orderBy('sort_order')->get()->map(fn ($c) => ['title' => $c->title, 'description' => $c->description, 'tools' => $c->skills->pluck('name')])->all()];
    }

    private function experience(Experience $experience): array
    {
        $description = $experience->description;
        $confidential = $experience->hasConfidentialDetails();
        if ($confidential) {
            $description = [];
            $approved = $experience->isTaprinella() ? Experience::approvedTaprinellaResponsibilities() : null;
            foreach (['fr', 'en'] as $locale) {
                $publicDescription = $experience->public_description[$locale] ?? null;
                $description[$locale] = filled($publicDescription) && ($approved === null || $publicDescription === $approved[$locale])
                    ? $publicDescription
                    : ($approved[$locale] ?? __('portfolio.confidential_experience_description', [], $locale));
            }
        }

        return ['organization' => $experience->organization, 'role' => $experience->role, 'period' => $experience->period,
            'current' => $experience->current, 'description' => $description,
            'contributions' => $confidential ? [] : ($experience->contributions ?? [])];
    }

    public function publication(Publication $p, bool $detail = true): array
    {
        $html = $this->markdown($p->translated('body'));

        return $this->withoutBody(['slug' => $p->translated('slug'), 'slugs' => $p->slug, 'title' => $p->translated('title'), 'description' => $p->translated('excerpt'),
            'date' => $p->published_at?->toDateString(), 'readingTime' => max(1, (int) ceil(str_word_count(strip_tags($html)) / 200)), 'status' => $p->status,
            'cover' => $p->cover ? Storage::url($p->cover) : null, 'langue' => app()->getLocale(), 'file' => '', 'html' => $html], $detail);
    }

    public function activity(Activity $a, bool $detail = true): array
    {
        return $this->withoutBody(['id' => (string) $a->id, 'slug' => $a->translated('slug'), 'slugs' => $a->slug, 'title' => $a->title,
            'description' => ['fr' => $this->activitySummary($a, 'fr'), 'en' => $this->activitySummary($a, 'en')], 'body' => $a->description, 'type' => in_array(mb_strtolower(trim($a->type)), ['formation', 'training'], true)
                ? ['fr' => __('portfolio.activity_type_training', [], 'fr'), 'en' => __('portfolio.activity_type_training', [], 'en')]
                : ['fr' => $a->type, 'en' => $a->type], 'role' => $a->role, 'location' => $a->location,
            'html' => ['fr' => $this->markdown($a->description['fr'] ?? ''), 'en' => $this->markdown($a->description['en'] ?? '')],
            'date' => $a->event_date?->toDateString(), 'externalUrl' => $a->external_url, 'status' => $a->status,
            'media' => $a->media->map(fn ($m) => ['src' => Storage::url($m->path), 'alt' => $m->alt])->all()], $detail);
    }

    /** List payloads drop the rendered body, which only detail pages display. */
    private function withoutBody(array $dto, bool $detail): array
    {
        return $detail ? $dto : array_diff_key($dto, ['html' => true, 'body' => true]);
    }

    public function activitySummary(Activity $activity, string $locale): string
    {
        return Str::squish(html_entity_decode(strip_tags($this->markdown($activity->translated('summary', $locale))), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public function markdown(string $body): string
    {
        return (string) Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
