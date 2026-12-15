<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Platform\Application\Services\LandingPageService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlatformLandingPageTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithRole(string $role): User
    {
        return User::create([
            'name' => ucfirst($role) . ' User',
            'email' => $role . '-' . Str::lower(Str::random(8)) . '@example.test',
            'phone' => '081200000099',
            'role' => $role,
            'status' => 'active',
            'password' => Hash::make('secret123'),
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(LandingPageService::CACHE_KEY_PUBLISHED);
    }

    public function test_permissions_block_unauthenticated_and_non_super_admin_users(): void
    {
        $this->getJson('/api/v2/platform/landing-page')->assertStatus(401);

        $owner = $this->createUserWithRole('owner');
        Sanctum::actingAs($owner);
        $this->getJson('/api/v2/platform/landing-page')->assertStatus(403);
        $this->postJson('/api/v2/platform/landing-page/publish', [])->assertStatus(403);

        $support = $this->createUserWithRole('platform_support');
        Sanctum::actingAs($support);
        $this->getJson('/api/v2/platform/landing-page')->assertStatus(403);

        $this->getJson('/api/v2/platform/landing-page/preview-by-token?token=invalid-token')
            ->assertStatus(403);

        $this->getJson('/api/v2/platform/landing-page/public')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');
    }

    public function test_draft_isolation_preview_publish_and_rollback_workflow(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        // 1. Load admin state (seeds baseline v1 published)
        $res = $this->getJson('/api/v2/platform/landing-page')->assertStatus(200);
        $sections = $res->json('data.draft.sections');
        $seo = $res->json('data.seo');
        $v1Id = (int) $res->json('data.summary.published_version_id');

        $this->assertNotEmpty($sections);
        $this->assertGreaterThan(0, $v1Id);

        // Record original public headline
        $publicBefore = $this->getJson('/api/v2/platform/landing-page/public')->assertStatus(200);
        $origHeadline = collect($publicBefore->json('data.sections'))
            ->firstWhere('section_key', 'hero')['content']['id']['headline'];

        // 2. Save a draft with modified headline & SEO
        $updatedSections = array_map(function ($sec) {
            if ($sec['section_key'] === 'hero') {
                $sec['content']['id']['headline'] = 'Headline Draft Baru Uji Coba';
                $sec['content']['en']['headline'] = 'New Draft Test Headline';
            }
            return $sec;
        }, $sections);
        $seo['id']['page_title'] = 'SalamPOS — Judul SEO Baru';

        $draftRes = $this->putJson('/api/v2/platform/landing-page/draft', [
            'label' => 'Update Copy Q4',
            'sections' => $updatedSections,
            'seo' => $seo,
        ])->assertStatus(200);

        $draftVersionId = (int) $draftRes->json('data.summary.draft_version_id');
        $this->assertNotSame($v1Id, $draftVersionId);

        // 3. Public endpoint MUST still return original headline (draft isolation)
        $publicDuringDraft = $this->getJson('/api/v2/platform/landing-page/public')->assertStatus(200);
        $headlineDuringDraft = collect($publicDuringDraft->json('data.sections'))
            ->firstWhere('section_key', 'hero')['content']['id']['headline'];
        $this->assertSame($origHeadline, $headlineDuringDraft);

        // 4. Preview token exposes the draft
        $previewTokenRes = $this->postJson('/api/v2/platform/landing-page/preview-token', [])
            ->assertStatus(200);
        $token = $previewTokenRes->json('data.token');

        $previewRes = $this->getJson("/api/v2/platform/landing-page/preview-by-token?token={$token}")
            ->assertStatus(200);
        $previewHeadline = collect($previewRes->json('data.sections'))
            ->firstWhere('section_key', 'hero')['content']['id']['headline'];
        $this->assertSame('Headline Draft Baru Uji Coba', $previewHeadline);

        // 5. Publish draft -> public endpoint updates immediately
        $this->postJson('/api/v2/platform/landing-page/publish', [
            'version_id' => $draftVersionId,
        ])->assertStatus(200);

        $publicAfterPublish = $this->getJson('/api/v2/platform/landing-page/public')->assertStatus(200);
        $headlineAfterPublish = collect($publicAfterPublish->json('data.sections'))
            ->firstWhere('section_key', 'hero')['content']['id']['headline'];
        $this->assertSame('Headline Draft Baru Uji Coba', $headlineAfterPublish);
        $this->assertSame('SalamPOS — Judul SEO Baru', $publicAfterPublish->json('data.seo.id.page_title'));

        // 6. Rollback to v1 -> public endpoint reverts cleanly
        $this->postJson("/api/v2/platform/landing-page/rollback/{$v1Id}", [])
            ->assertStatus(200);

        $publicAfterRollback = $this->getJson('/api/v2/platform/landing-page/public')->assertStatus(200);
        $headlineAfterRollback = collect($publicAfterRollback->json('data.sections'))
            ->firstWhere('section_key', 'hero')['content']['id']['headline'];
        $this->assertSame($origHeadline, $headlineAfterRollback);
    }

    public function test_pricing_context_reads_official_plans_and_media_delete_guards_active_images(): void
    {
        Storage::fake('public');
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        // Official pricing context check
        $publicRes = $this->getJson('/api/v2/platform/landing-page/public')->assertStatus(200);
        $plans = $publicRes->json('data.pricing_context.plans');
        $this->assertIsArray($plans);
        $this->assertGreaterThanOrEqual(4, count($plans));
        $planCodes = array_column($plans, 'code');
        foreach (['TRIAL', 'STARTER', 'BUSINESS', 'ENTERPRISE'] as $expectedCode) {
            $this->assertContains($expectedCode, $planCodes);
        }
        $this->assertNotContains('PRO', $planCodes);
        $this->assertIsArray($publicRes->json('data.pricing_context.addons'));

        // Reject invalid file type
        $badFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');
        $this->postJson('/api/v2/platform/landing-page/media', [
            'image' => $badFile,
        ])->assertStatus(422);

        // Upload valid image
        $goodImage = UploadedFile::fake()->image('hero-test.png', 800, 500);
        $uploadRes = $this->postJson('/api/v2/platform/landing-page/media', [
            'image' => $goodImage,
        ])->assertStatus(201);

        $mediaId = (int) $uploadRes->json('data.id');
        $mediaUrl = (string) $uploadRes->json('data.url');

        // Use this image in Hero and publish
        $adminRes = $this->getJson('/api/v2/platform/landing-page')->assertStatus(200);
        $sections = array_map(function ($sec) use ($mediaUrl) {
            if ($sec['section_key'] === 'hero') {
                $sec['content']['media']['heroImageUrl'] = $mediaUrl;
            }
            return $sec;
        }, $adminRes->json('data.draft.sections'));

        $draftRes = $this->putJson('/api/v2/platform/landing-page/draft', [
            'sections' => $sections,
        ])->assertStatus(200);
        $draftId = (int) $draftRes->json('data.summary.draft_version_id');

        $this->postJson('/api/v2/platform/landing-page/publish', [
            'version_id' => $draftId,
        ])->assertStatus(200);

        // Deleting image used by active published version MUST be blocked
        $this->deleteJson("/api/v2/platform/landing-page/media/{$mediaId}")
            ->assertStatus(422);

        // Upload a second unused image and delete it -> succeeds
        $unusedImage = UploadedFile::fake()->image('unused.webp', 400, 300);
        $unusedRes = $this->postJson('/api/v2/platform/landing-page/media', [
            'image' => $unusedImage,
        ])->assertStatus(201);

        $this->deleteJson('/api/v2/platform/landing-page/media/' . $unusedRes->json('data.id'))
            ->assertStatus(200);
    }

    public function test_xss_dangerous_url_sanitization_and_locale_isolation(): void
    {
        $superAdmin = $this->createUserWithRole('super_admin');
        Sanctum::actingAs($superAdmin);

        $res = $this->getJson('/api/v2/platform/landing-page')->assertStatus(200);
        $sections = $res->json('data.draft.sections');
        $seo = $res->json('data.seo');
        $origEnHeadline = collect($sections)->firstWhere('section_key', 'hero')['content']['en']['headline'];

        $updatedSections = array_map(function ($sec) {
            if ($sec['section_key'] === 'hero') {
                $sec['content']['id']['headline'] = '<script>alert(1)</script>Kasir Aman';
                $sec['content']['media']['heroImageUrl'] = 'javascript:alert(1)';
            }
            return $sec;
        }, $sections);
        $seo['id']['og_image'] = 'data:text/html,<script>alert(1)</script>';

        $draftRes = $this->putJson('/api/v2/platform/landing-page/draft', [
            'sections' => $updatedSections,
            'seo' => $seo,
        ])->assertStatus(200);

        $savedHero = collect($draftRes->json('data.draft.sections'))
            ->firstWhere('section_key', 'hero');

        // Script tag stripped, EN locale untouched, dangerous URLs nulled
        $this->assertSame('alert(1)Kasir Aman', $savedHero['content']['id']['headline']);
        $this->assertSame($origEnHeadline, $savedHero['content']['en']['headline']);
        $this->assertNull($savedHero['content']['media']['heroImageUrl']);
        $this->assertNull($draftRes->json('data.seo.id.og_image'));
    }
}
