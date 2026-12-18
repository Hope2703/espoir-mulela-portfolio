<?php

namespace Tests\Feature;

use App\Mail\ContactMessageReceived;
use App\Models\Activity;
use App\Models\Certification;
use App\Models\ContactMessage;
use App\Models\Education;
use App\Models\Experience;
use App\Models\PageView;
use App\Models\Project;
use App\Models\Publication;
use App\Models\SiteSetting;
use App\Models\Skill;
use App\Models\SkillCategory;
use App\Models\SocialLink;
use App\Models\User;
use App\Services\PortfolioData;
use Database\Seeders\PortfolioContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PortfolioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['inertia.ssr.enabled' => false, 'portfolio.admin_email' => 'admin@example.test', 'portfolio.send_confirmation' => false]);
        Storage::fake('public');
        $this->seed(PortfolioContentSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    private function payload(string $type = 'projects'): array
    {
        $data = ['title' => ['fr' => 'Projet test', 'en' => 'Test project'], 'slug' => ['fr' => 'test-fr', 'en' => 'test-en'],
            'excerpt' => ['fr' => 'Résumé', 'en' => 'Summary'], 'description' => ['fr' => 'Description', 'en' => 'Description'],
            'status' => 'draft', 'sort_order' => 5, 'published_at' => null];

        return $data + match ($type) {
            'projects' => ['featured' => false, 'confidential' => false],
            'activities' => ['type' => 'Workshop', 'summary' => ['fr' => 'Résumé', 'en' => 'Summary'], 'role' => ['fr' => 'Test', 'en' => 'Test'], 'location' => ['fr' => 'Test', 'en' => 'Test'], 'event_date' => '2026-01-01'],
            'publications' => ['body' => ['fr' => '# Titre\nTexte', 'en' => '# Title\nText']],
        };
    }

    public function test_homepages_and_public_indexes(): void
    {
        foreach (['/' => 'fr', '/en' => 'en', '/projets' => 'fr', '/en/projects' => 'en', '/a-propos' => 'fr', '/en/about' => 'en', '/activites' => 'fr', '/publications' => 'fr', '/contact' => 'fr'] as $url => $locale) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->where('locale', $locale)->where('portfolio.name', 'Espoir Mulela Mastolo'));
        }
        $this->assertDatabaseCount('projects', 11);
        $this->assertDatabaseCount('activities', 1);
        $this->assertDatabaseCount('publications', 0);
    }

    public function test_public_image_responses_have_the_binary_file_headers(): void
    {
        $path = 'images/projects/culinapos/public-preview.jpg';
        $size = (string) filesize(public_path($path));

        foreach (['/'.$path, '/storage/'.$path] as $url) {
            foreach (['GET', 'HEAD'] as $method) {
                $this->call($method, $url)->assertOk()
                    ->assertHeader('Content-Type', 'image/jpeg')
                    ->assertHeader('Content-Length', $size)
                    ->assertHeader('X-Content-Type-Options', 'nosniff');
            }
        }
    }

    public function test_every_real_project_in_both_languages_and_content_parity(): void
    {
        $source = json_decode(file_get_contents(database_path('seeders/data/portfolio.json')), true);
        foreach ($source['projects'] as $original) {
            if (($original['status'] ?? 'published') !== 'published') {
                continue;
            }
            $p = Project::where('content_key', $original['id'])->firstOrFail();
            $this->assertEquals($original['title'], $p->title);
            $this->assertEquals($original['description'], $p->description);
            foreach (['fr', 'en'] as $l) {
                $this->get(route('public.'.$l.'.projects.show', ['slug' => $p->translated('slug', $l)]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/project-show')->where('project.title', app(PortfolioData::class)->project($p)['title']));
            }
        }
        $this->assertDatabaseCount('experiences', 4);
        $this->assertDatabaseCount('education', 3);
        $this->assertDatabaseCount('certifications', 2);
        $this->assertDatabaseCount('project_media', 13);
    }

    public function test_locale_switch_resolves_translated_slug(): void
    {
        $p = Project::first();
        $p->update(['slug' => ['fr' => 'version-francaise', 'en' => 'english-version']]);
        $this->get('/projets/version-francaise')->assertInertia(fn (Assert $page) => $page->where('meta.switchUrl', '/en/projects/english-version'));
        $this->get('/en/projects/english-version')->assertInertia(fn (Assert $page) => $page->where('meta.switchUrl', '/projets/version-francaise'));
    }

    public function test_guests_non_admins_and_registration(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/register')->assertNotFound();
        $this->post('/register', [])->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->post('/admin/projects', $this->payload())->assertForbidden();
    }

    public function test_login_and_logout_use_standard_sessions(): void
    {
        $user = $this->admin();
        $user->update(['password' => 'A-test-password-123']);
        $this->post('/login', ['email' => $user->email, 'password' => 'A-test-password-123'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_project_activity_and_publication_crud(): void
    {
        $this->actingAs($this->admin());
        foreach (['projects' => Project::class, 'activities' => Activity::class, 'publications' => Publication::class] as $type => $model) {
            $data = $this->payload($type);
            $this->post('/admin/'.$type, $data)->assertSessionHasNoErrors()->assertRedirect();
            $item = $model::where('slug->fr', 'test-fr')->firstOrFail();
            $this->get('/admin/'.$type.'/'.$item->id.'/edit')->assertOk();
            $this->get('/admin/'.$type.'/'.$item->id.'/preview')->assertOk()->assertInertia(fn (Assert $page) => $page->where('preview', true)->where('meta.robots', 'noindex, follow'));
            $data['title']['fr'] = 'Modification';
            $data['status'] = 'published';
            $this->put('/admin/'.$type.'/'.$item->id, $data)->assertSessionHasNoErrors();
            $this->assertSame('Modification', $item->fresh()->title['fr']);
            $segment = ['projects' => 'projets', 'activities' => 'activites', 'publications' => 'publications'][$type];
            $this->get('/'.$segment.'/test-fr')->assertOk();
            $this->delete('/admin/'.$type.'/'.$item->id)->assertRedirect();
            $this->assertSoftDeleted($item);
            $this->get('/'.$segment.'/test-fr')->assertNotFound();
        }
    }

    public function test_drafts_archives_future_content_and_preview_are_private(): void
    {
        $this->actingAs($this->admin())->post('/admin/projects', $this->payload())->assertSessionHasNoErrors();
        $p = Project::where('slug->fr', 'test-fr')->first();
        $this->get('/projets/test-fr')->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee('test-fr');
        $this->actingAs($this->admin())->get('/admin/projects/'.$p->id.'/preview')->assertOk();
        auth()->logout();
        $this->get('/admin/projects/'.$p->id.'/preview')->assertRedirect('/login');
        $p->update(['status' => 'published', 'published_at' => now()->addDay()]);
        $this->get('/projets/test-fr')->assertNotFound();
        $p->update(['published_at' => now()->subDay()]);
        $this->get('/projets/test-fr')->assertOk();
        $p->update(['status' => 'archived']);
        $this->get('/projets/test-fr')->assertNotFound();
    }

    public function test_slug_uniqueness_and_bilingual_validation(): void
    {
        $this->actingAs($this->admin());
        $data = $this->payload();
        $data['slug']['fr'] = Project::first()->slug['fr'];
        $this->post('/admin/projects', $data)->assertSessionHasErrors('slug.fr');
        $data['title']['en'] = '';
        $this->post('/admin/projects', $data)->assertSessionHasErrors('title.en');
    }

    public function test_contact_validation_persistence_and_notification(): void
    {
        Mail::fake();
        $this->from('/contact')->post('/contact', [])->assertSessionHasErrors(['name', 'email', 'subject', 'message']);
        $data = ['name' => 'Visiteur test', 'email' => 'visitor@example.test', 'subject' => 'Conversation', 'message' => 'Un message de test assez long pour la validation.', 'contact_check' => ''];
        $this->post('/contact', $data)->assertRedirect('/contact')->assertSessionHas('success');
        $this->assertDatabaseHas('contact_messages', ['email' => 'visitor@example.test']);
        Mail::assertSent(ContactMessageReceived::class, fn ($mail) => $mail->hasTo('admin@example.test') && $mail->contact->subject === 'Conversation');
    }

    public function test_contact_honeypot_and_throttle(): void
    {
        Mail::fake();
        $data = ['name' => 'Robot', 'email' => 'bot@example.test', 'subject' => 'Test', 'message' => 'Message de test avec honeypot rempli.', 'contact_check' => 'bot.test'];
        $this->post('/contact', $data)->assertRedirect();
        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingSent();
        // The trap must not be named like a field that browsers autofill.
        $this->get('/contact')->assertDontSee('name="website"', false);
        for ($i = 0; $i < 2; $i++) {
            $this->post('/contact', $data)->assertRedirect();
        }
        $this->post('/contact', $data)->assertStatus(429);
    }

    public function test_analytics_counts_visitors_without_raw_ip_and_ignores_admin_bots(): void
    {
        $this->get('/');
        $this->get('/projets/culinapos');
        $this->assertDatabaseCount('page_views', 2);
        $this->assertSame(1, PageView::distinct()->count('visitor_hash'));
        $this->assertDatabaseHas('page_views', ['viewable_type' => 'projects', 'viewable_id' => Project::where('content_key', 'culinapos')->value('id')]);
        $this->withHeader('User-Agent', 'Googlebot')->get('/');
        $this->assertDatabaseCount('page_views', 2);
        $this->withHeader('User-Agent', 'Browser')->actingAs($this->admin())->get('/');
        $this->assertDatabaseCount('page_views', 2);
        $this->assertFalse(Schema::hasColumn('page_views', 'ip'));
    }

    public function test_unused_social_events_route_is_removed(): void
    {
        $this->post('/events', [])->assertNotFound();
        $this->assertFalse(Schema::hasTable('analytics_events'));
    }

    public function test_seo_server_metadata_and_sitemap(): void
    {
        config(['portfolio.indexable' => true]);
        $this->get('/projets/libiki-lya-kongo')->assertSee('rel="canonical"', false)->assertSee('hreflang="en"', false)->assertSee('application/ld+json', false)->assertSee('og:title', false);
        $this->get('/sitemap.xml')->assertOk()->assertSee('/projets/libiki-lya-kongo')->assertSee('/en/projects/libiki-lya-kongo')->assertDontSee('/admin');
        $this->get('/robots.txt')->assertSee('Disallow: /admin');
    }

    public function test_confidential_project_serializes_no_media_or_links_even_if_previously_audited(): void
    {
        $p = Project::where('confidential', true)->firstOrFail();
        $p->update(['external_url' => 'https://private.example.test', 'status' => 'published', 'published_at' => now()]);
        $p->media()->create(['path' => 'private-unapproved.png', 'alt' => ['fr' => 'Privé', 'en' => 'Private'], 'type' => 'desktop', 'width' => 200, 'height' => 200, 'sort_order' => 99]);
        $this->get('/projets/'.$p->slug['fr'])->assertInertia(fn (Assert $page) => $page->where('project.media', [])->where('project.links', []))->assertDontSee('private.example.test')->assertDontSee('private-unapproved.png');
        $this->actingAs($this->admin())->post('/admin/media', ['owner_type' => 'project', 'owner_id' => $p->id, 'type' => 'desktop', 'sort_order' => 0, 'alt' => ['fr' => 'Image', 'en' => 'Image'], 'file' => UploadedFile::fake()->image('test.jpg', 200, 200)])->assertSessionHasErrors('owner_id');
    }

    public function test_upload_alt_order_and_safe_deletion(): void
    {
        $this->actingAs($this->admin());
        $p = Project::where('confidential', false)->where('status', 'published')->orderBy('id')->firstOrFail();
        $this->post('/admin/media', ['owner_type' => 'project', 'owner_id' => $p->id, 'type' => 'cover', 'sort_order' => 0, 'alt' => ['fr' => 'Aperçu', 'en' => 'Preview'], 'file' => UploadedFile::fake()->image('../../evil.jpg', 400, 400)])->assertSessionHasNoErrors();
        $media = $p->media()->reorder()->latest('id')->first();
        $this->assertStringStartsWith('uploads/project/', $media->path);
        Storage::disk('public')->assertExists($media->path);
        $this->put('/admin/media/project/'.$media->id, ['alt' => ['fr' => 'Modifié', 'en' => 'Updated'], 'sort_order' => 1, 'type' => 'cover'])->assertSessionHasNoErrors();
        $this->delete('/admin/media/project/'.$media->id)->assertSessionHas('error');
        $this->assertModelExists($media);
        $p->update(['status' => 'draft']);
        $this->delete('/admin/media/project/'.$media->id)->assertSessionHas('success');
        Storage::disk('public')->assertMissing($media->path);
    }

    public function test_upload_rejects_svg_and_invalid_owner(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/media', ['owner_type' => 'project', 'owner_id' => 1, 'type' => 'desktop', 'sort_order' => 0, 'alt' => ['fr' => 'Test', 'en' => 'Test'], 'file' => UploadedFile::fake()->create('payload.svg', 2, 'image/svg+xml')])->assertSessionHasErrors('file');
    }

    public function test_activity_description_renders_safe_markdown_in_both_languages_and_preserves_source(): void
    {
        $summary = ['fr' => '**Python** & [ETL](https://example.test)', 'en' => "## Current work\n\n**Python** & [ETL](https://example.test)"];
        $plainSummary = ['fr' => 'Python & ETL', 'en' => 'Current work Python & ETL'];
        $description = [];
        foreach (['fr' => 'Solutions', 'en' => 'Solutions EN'] as $locale => $title) {
            $description[$locale] = "## {$title}\n\nPremier paragraphe.\n\nDeuxième paragraphe avec `code`.\n\n### Détails\n\n- Python\n- Machine Learning\n\n[Lien](https://example.com)\n\n[Dangereux](javascript:alert(1))\n\n<span onclick=\"alert(1)\">HTML brut</span>\n\n<script>alert(1)</script>";
        }
        $activity = Activity::create(array_replace($this->payload('activities'), ['summary' => $summary, 'description' => $description, 'status' => 'published', 'published_at' => now()->subDay()]));
        foreach (['fr' => '/activites/test-fr', 'en' => '/en/activities/test-en'] as $locale => $url) {
            $html = app(PortfolioData::class)->activity($activity)['html'][$locale];
            foreach (['<h2>', '<h3>', '<ul>', '<li>Python</li>', '<li>Machine Learning</li>', '<p>Premier paragraphe.</p>', '<p>Deuxième paragraphe', '<code>code</code>', 'href="https://example.com"'] as $fragment) {
                $this->assertStringContainsString($fragment, $html);
            }
            foreach (['<script', '<span', 'onclick=', 'javascript:'] as $fragment) {
                $this->assertStringNotContainsString($fragment, $html);
            }
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('locale', $locale)->where('activity.html.'.$locale, $html)
                ->where('activity.description.'.$locale, $plainSummary[$locale])->where('meta.description', $plainSummary[$locale]));
        }
        $this->assertEquals($summary, $activity->fresh()->summary);
        $storedDescription = $activity->fresh()->description;
        foreach (['fr', 'en'] as $locale) {
            $this->assertSame($description[$locale], $storedDescription[$locale]);
        }
    }

    public function test_activity_without_description_and_publication_markdown_remain_functional(): void
    {
        $activity = Activity::create(array_replace($this->payload('activities'), ['description' => null, 'status' => 'published', 'published_at' => now()->subDay()]));
        foreach (['/activites/test-fr', '/en/activities/test-en'] as $url) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('activity.html.fr', '')->where('activity.html.en', ''));
        }
        $publication = Publication::create(array_replace($this->payload('publications'), ['body' => ['fr' => "## Publication FR\n\n- Élément", 'en' => "## Publication EN\n\n- Item"], 'status' => 'published', 'published_at' => now()->subDay()]));
        foreach (['fr' => '/publications/test-fr', 'en' => '/en/publications/test-en'] as $locale => $url) {
            $html = app(PortfolioData::class)->markdown($publication->body[$locale]);
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('publication.html', $html));
        }
    }

    public function test_markdown_strips_html_and_unsafe_links(): void
    {
        $html = app(PortfolioData::class)->markdown('<script>alert(1)</script>\n[click](javascript:alert(1))\n# Title');
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
    }

    public function test_messages_and_settings_admin_modules(): void
    {
        $this->actingAs($this->admin());
        $message = ContactMessage::create(['name' => 'Test', 'email' => 'test@example.test', 'subject' => 'Message', 'message' => 'Texte']);
        $this->get('/admin/messages/'.$message->id)->assertOk();
        $this->assertNotNull($message->fresh()->read_at);
        $this->patch('/admin/messages/'.$message->id, ['action' => 'archive'])->assertSessionHasNoErrors();
        $this->assertNotNull($message->fresh()->archived_at);
        $settings = SiteSetting::pluck('value', 'key')->all();
        $settings['name'] = 'Espoir Mulela Mastolo';
        $this->put('/admin/settings', $settings)->assertSessionHasNoErrors();
        foreach (['/admin', '/admin/settings', '/admin/media', '/admin/messages', '/admin/experiences', '/admin/education', '/admin/certifications', '/admin/skills', '/admin/skill-categories', '/admin/social-links'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_seed_updates_owned_content_but_keeps_slugs_media_and_admin_content(): void
    {
        $p = Project::where('content_key', 'whasend')->firstOrFail();
        $p->update(['title' => ['fr' => 'Ancien titre', 'en' => 'Old title'], 'slug' => ['fr' => 'whasend-fr', 'en' => 'whasend-en']]);
        $media = $p->media()->pluck('id')->all();
        $publication = Publication::create(['title' => ['fr' => 'Note', 'en' => 'Note'], 'slug' => ['fr' => 'note-admin', 'en' => 'admin-note'], 'excerpt' => ['fr' => 'Résumé', 'en' => 'Summary'], 'body' => ['fr' => 'Texte', 'en' => 'Text'], 'status' => 'draft']);
        $this->seed(PortfolioContentSeeder::class);
        $this->assertSame('WhaSend', $p->fresh()->title['fr']);
        $this->assertEquals(['fr' => 'whasend-fr', 'en' => 'whasend-en'], $p->fresh()->slug);
        $this->assertSame($media, $p->media()->pluck('id')->all());
        $this->assertTrue($publication->fresh()->exists);
        $this->assertDatabaseCount('projects', 11);
        $this->assertSame('archived', Project::where('content_key', Project::INSTITUTIONAL_KEY)->sole()->status);
    }

    public function test_journey_and_social_records_can_be_created_edited_and_deleted(): void
    {
        $this->actingAs($this->admin());
        $translated = ['fr' => 'Texte de test', 'en' => 'Test text'];
        $common = ['organization' => 'Organisation de test', 'description' => $translated, 'sort_order' => 90];
        $records = [
            'experiences' => [$common + ['role' => $translated, 'period' => '2026', 'started_at' => null, 'ended_at' => null, 'current' => false, 'contributions' => []], Experience::class],
            'education' => [$common + ['title' => $translated, 'period' => '2026', 'started_at' => null, 'ended_at' => null, 'current' => false], Education::class],
            'certifications' => [$common + ['title' => $translated], Certification::class],
            'skill-categories' => [['title' => $translated, 'description' => $translated, 'sort_order' => 90], SkillCategory::class],
            'skills' => [['name' => 'Test skill', 'visible' => true, 'skill_category_id' => SkillCategory::first()->id, 'sort_order' => 90], Skill::class],
            'social-links' => [['platform' => 'GitHub', 'url' => 'https://github.com/test-account', 'enabled' => false, 'sort_order' => 90], SocialLink::class],
        ];
        foreach ($records as $module => [$data, $model]) {
            $before = $model::count();
            $this->post('/admin/'.$module, $data)->assertSessionHasNoErrors()->assertRedirect('/admin/'.$module);
            $this->assertSame($before + 1, $model::count());
            $item = $model::orderByDesc('id')->first();
            $data['sort_order'] = 91;
            $this->put('/admin/'.$module.'/'.$item->id, $data)->assertSessionHasNoErrors();
            $this->assertSame(91, $item->fresh()->sort_order);
            $this->delete('/admin/'.$module.'/'.$item->id)->assertSessionHas('success');
            $this->assertSame($before, $model::count());
        }
    }

    public function test_original_asset_hashes_are_preserved(): void
    {
        $fixture = json_decode(file_get_contents(base_path('tests/fixtures/parity.json')), true);
        foreach ($fixture['assets'] as $asset) {
            $this->assertSame($asset['sha256'], hash_file('sha256', public_path('images/'.$asset['path'])));
        }
    }
}
