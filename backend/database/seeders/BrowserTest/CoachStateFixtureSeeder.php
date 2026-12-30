<?php

namespace Database\Seeders\BrowserTest;

use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\CoachRestrictionService;
use App\Coach\Photos\CoachPhotoProcessor;
use App\Coach\Photos\CoachPhotoStore;
use App\CoachServices\ServiceRestrictionService;
use App\Enums\AccountStatus;
use App\Enums\CoachActorType;
use App\Enums\LearningArea;
use App\Enums\RestrictionReasonCategory;
use App\Enums\ServiceDeliveryFormat;
use App\Enums\ServiceStatus;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\CoachService;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Fixed fictional accounts for the browser journeys (research R17; tasks.md T065; quickstart §5).
 *
 * Runs only through the guarded launcher (`backend/scripts/browser-test-backend.ps1 -Reset`), right after
 * `migrate:fresh` on brightpath_browser_test. It takes no account argument and cannot target any other account, so
 * it is a controlled fixture, not an operational tool (FR-106, TR-028). Increment 2 states, extended with the
 * Increment 3 Active and Paused profiles (T079) and the Increment 4 restricted, eligibility-lost, account-not-active and
 * lifecycle fixtures (T088), and with the Feature 004 service fixtures (T046).
 *
 * Every address is on the reserved `browser-test.example` domain. The shared password is a fixture value for these
 * fictional accounts on an isolated local database only; it protects nothing real.
 */
class CoachStateFixtureSeeder extends Seeder
{
    public const PASSWORD = 'Browser fixture pass 2026';

    /**
     * Fixture accounts by key: [email, first name, last name, allowlisted for development activation].
     * The launcher's BRIGHTPATH_DEV_COACH_ACCOUNTS must equal the allowlisted set exactly (checked below).
     */
    public const ACCOUNTS = [
        'none' => ['bt.none@browser-test.example', 'Ana', 'Reyes', true],
        'none2' => ['bt.none2@browser-test.example', 'Ben', 'Cruz', true],
        'draft' => ['bt.draft@browser-test.example', 'Carla', 'Santos', true],
        'ready' => ['bt.ready@browser-test.example', 'Dino', 'Garcia', true],
        'photo' => ['bt.photo@browser-test.example', 'Ella', 'Lopez', true],
        'notlisted' => ['bt.notlisted@browser-test.example', 'Fe', 'Torres', false],
        'deactivated' => ['bt.deactivated@browser-test.example', 'Gino', 'Ramos', true],
        'ineligible' => ['bt.ineligible@browser-test.example', 'Hana', 'Flores', false],
        // Increment 3 (T079): Active with a photo (J5 profile path, J6 active), Paused with a photo (J6 paused,
        // Paused banner) and Active without a photo (J4 profile modal and edit-permission revocation).
        'active' => ['bt.active@browser-test.example', 'Ivy', 'Mendoza', true],
        'paused' => ['bt.paused@browser-test.example', 'Jun', 'Bautista', true],
        'editor' => ['bt.editor@browser-test.example', 'Kim', 'Navarro', true],
        // Increment 4 (T088). Suspended over each underlying status (allowlisted, so the restriction is shown to take
        // precedence over eligibility); eligibility lost after activation while Paused; account not active; J7
        // lifecycle walk-through, stale Pause and a Deactivated Coach without eligibility; J2(d)/J4(d) revocation.
        'suspactive' => ['bt.suspactive@browser-test.example', 'Lea', 'Aquino', true],
        'susppaused' => ['bt.susppaused@browser-test.example', 'Mon', 'Castillo', true],
        'suspdeact' => ['bt.suspdeact@browser-test.example', 'Nia', 'Villanueva', true],
        'inelpaused' => ['bt.inelpaused@browser-test.example', 'Oscar', 'Domingo', false],
        'inactive' => ['bt.inactive@browser-test.example', 'Pia', 'Salazar', true],
        'lifecycle' => ['bt.lifecycle@browser-test.example', 'Quin', 'Morales', true],
        'stale' => ['bt.stale@browser-test.example', 'Rosa', 'Pascual', true],
        'deactnl' => ['bt.deactnl@browser-test.example', 'Sam', 'Ocampo', false],
        'revoke' => ['bt.revoke@browser-test.example', 'Tess', 'Marquez', true],
        // Feature 004 (T046): no services yet; every status, for editing and lifecycle; a long list; Paused with
        // services; restricted services with and without an explanation; outdated references; and another Coach's service.
        'svcnew' => ['bt.svcnew@browser-test.example', 'Uma', 'Valdez', true],
        'svcedit' => ['bt.svcedit@browser-test.example', 'Vic', 'Soriano', true],
        'svcmany' => ['bt.svcmany@browser-test.example', 'Wena', 'Padilla', true],
        'svcpaused' => ['bt.svcpaused@browser-test.example', 'Xander', 'Rosales', true],
        'svcrestr' => ['bt.svcrestr@browser-test.example', 'Yna', 'Mercado', true],
        'svcold' => ['bt.svcold@browser-test.example', 'Zed', 'Alonzo', true],
        'svcother' => ['bt.svcother@browser-test.example', 'Alma', 'Buenaventura', true],
    ];

    /** The number of services of `svcmany` (SC-010). */
    public const MANY_SERVICES = 200;

    public function run(): void
    {
        $directory = BrowserTestEnvironment::assertSafe();
        $this->assertAllowlistMatches();

        // migrate:fresh has just removed every photo row, so every photo file left in the browser-test root is an
        // orphan. File-level clearing only: matching names, regular files, no recursion; the marker stays (R10).
        foreach ($directory->listMatchingFiles() as $filename) {
            $directory->deleteFile($filename);
        }

        $users = [];
        foreach (self::ACCOUNTS as $key => [$email, $first, $last]) {
            $users[$key] = $this->account($email, $first, $last);
        }

        // An unfinished draft saved at step 2 (step 1 complete): resume lands on step 2.
        CoachOnboardingDraft::factory()->for($users['draft'])->create([
            'current_step' => 2,
            'revision' => 2,
            'data' => array_merge(CoachOnboardingDraft::emptyData(), [
                'headline' => 'Mathematics and physics coach',
                'introduction' => 'I help high school learners understand algebra and physics through worked examples.',
                'languages' => ['fil', 'en'],
            ]),
        ]);

        // Activation-ready drafts on Review: allowlisted (J3 success) and not allowlisted (J3 honest denial).
        CoachOnboardingDraft::factory()->for($users['ready'])->complete()->create(['revision' => 4]);
        CoachOnboardingDraft::factory()->for($users['notlisted'])->complete()->create(['revision' => 4]);

        // A fresh draft on step 1 for the photo journey (J5, onboarding path).
        CoachOnboardingDraft::factory()->for($users['photo'])->create();

        // Interim status view (ui-routes §2.1): a Deactivated Coach and an eligibility-lost Coach (an Active
        // profile whose account is not on the development allowlist).
        CoachProfile::factory()->for($users['deactivated'])->deactivated()->create();
        CoachProfile::factory()->for($users['ineligible'])->create();

        // Increment 3 (T079). Photos go through the real pipeline: the R9 processor, then the store's
        // reserve → write → finalize into the browser-test photo root, then a profile save that attaches them.
        $active = CoachProfile::factory()->for($users['active'])->create([
            'headline' => 'English conversation and IELTS coach',
            'introduction' => 'I help learners speak English with confidence through short, practical conversation drills.',
            'experience' => 'Five years of one-to-one conversation coaching (fictional fixture).',
        ]);
        $this->attachGeneratedPhoto($users['active'], $active, [40, 110, 170]);

        $paused = CoachProfile::factory()->for($users['paused'])->paused()->create([
            'headline' => 'Guitar and music theory coach',
            'introduction' => 'I teach beginner guitar and the music theory behind the songs learners love.',
        ]);
        $this->attachGeneratedPhoto($users['paused'], $paused, [170, 90, 40]);

        CoachProfile::factory()->for($users['editor'])->create([
            'headline' => 'Algebra and geometry coach',
            'introduction' => 'I help learners build strong algebra and geometry foundations with clear, worked steps.',
        ]);

        // Increment 4 (T088). Restrictions go through CoachRestrictionService only (actor: system fixture), so the
        // underlying participation status is preserved under the overlay and the records are real.
        $restrictions = app(CoachRestrictionService::class);
        foreach (['suspactive' => null, 'susppaused' => 'paused', 'suspdeact' => 'deactivated'] as $key => $underlying) {
            $factory = CoachProfile::factory()->for($users[$key]);
            $factory = match ($underlying) {
                'paused' => $factory->paused(),
                'deactivated' => $factory->deactivated(),
                default => $factory,
            };
            $restrictions->apply($factory->create(), RestrictionReasonCategory::Policy, CoachActorType::System);
        }

        CoachProfile::factory()->for($users['inelpaused'])->paused()->create();
        CoachProfile::factory()->for($users['inactive'])->create();
        $users['inactive']->forceFill(['status' => AccountStatus::Suspended->value])->save();
        CoachProfile::factory()->for($users['lifecycle'])->create();
        CoachProfile::factory()->for($users['stale'])->create();
        CoachProfile::factory()->for($users['deactnl'])->deactivated()->create();
        CoachProfile::factory()->for($users['revoke'])->create([
            'headline' => 'Chemistry and biology coach',
            'introduction' => 'I help senior high learners connect chemistry and biology ideas through everyday examples.',
        ]);

        $this->services($users);

        $this->command?->info('Browser-test fixtures seeded: '.count(self::ACCOUNTS).' fictional accounts.');
    }

    /**
     * Feature 004 services (T046). Fictional, on the fictional location reference; restrictions go through
     * ServiceRestrictionService only.
     *
     * @param  array<string, User>  $users
     */
    private function services(array $users): void
    {
        $profiles = [];
        foreach (['svcnew', 'svcedit', 'svcmany', 'svcpaused', 'svcrestr', 'svcold', 'svcother'] as $key) {
            $factory = CoachProfile::factory()->for($users[$key]);
            $profiles[$key] = ($key === 'svcpaused' ? $factory->paused() : $factory)->create([
                'headline' => 'Web development coach',
                'introduction' => 'I help beginners build their first web projects through short, guided exercises.',
            ]);
        }
        $service = fn (string $key, ServiceStatus $status, array $attributes) => CoachService::factory()
            ->for($profiles[$key], 'profile')->status($status)->create($attributes);
        $city = ['delivery_format' => ServiceDeliveryFormat::FaceToFace, 'area_id' => 'TEST-A1', 'area_name' => 'Testland Province',
            'city_id' => 'TEST-C1', 'city_name' => 'Sample City'];

        $service('svcedit', ServiceStatus::Published, ['title' => 'Published web basics', ...$city]);
        $service('svcedit', ServiceStatus::Unpublished, ['title' => 'Unpublished PHP practice']);
        CoachService::factory()->for($profiles['svcedit'], 'profile')->titleOnly()->create(['title' => 'Unfinished draft idea']);
        $service('svcedit', ServiceStatus::Archived, ['title' => 'Archived old course']);

        // 200 services in every status. Groups of three share one update time, so paging needs the fixed tie-break.
        $statuses = [ServiceStatus::Published, ServiceStatus::Draft, ServiceStatus::Unpublished, ServiceStatus::Published, ServiceStatus::Archived];
        for ($i = 1; $i <= self::MANY_SERVICES; $i++) {
            $updated = now()->subMinutes(1000 - intdiv($i, 3));
            $service('svcmany', $statuses[$i % 5], [
                'title' => sprintf('%s lesson %03d', $i % 2 === 0 ? 'Guitar' : 'Coding', $i),
                'created_at' => $updated,
                'updated_at' => $updated,
            ]);
        }

        $service('svcpaused', ServiceStatus::Published, ['title' => 'Paused published service']);
        $service('svcpaused', ServiceStatus::Unpublished, ['title' => 'Paused unpublished service']);

        $restrictions = app(ServiceRestrictionService::class);
        $restrictions->apply($service('svcrestr', ServiceStatus::Published, ['title' => 'Restricted with explanation']),
            RestrictionReasonCategory::Policy, CoachActorType::System, 'Please remove the phone number from the description.');
        $restrictions->apply($service('svcrestr', ServiceStatus::Unpublished, ['title' => 'Restricted without explanation']),
            RestrictionReasonCategory::Policy, CoachActorType::System);
        $service('svcrestr', ServiceStatus::Published, ['title' => 'Unrestricted neighbour']);

        $service('svcold', ServiceStatus::Published, ['title' => 'Undeclared area service', 'learning_area' => LearningArea::Languages]);
        $service('svcold', ServiceStatus::Unpublished, ['title' => 'Unpublished language lessons', 'learning_area' => LearningArea::Languages]);
        $service('svcold', ServiceStatus::Draft, ['title' => 'Unsupported place service', ...$city, 'area_id' => 'TEST-GONE',
            'area_name' => 'Former Province', 'city_id' => 'TEST-GONE-C', 'city_name' => 'Former Town']);
        $service('svcold', ServiceStatus::Published, ['title' => 'Renamed place service', ...$city,
            'city_id' => 'TEST-C8', 'city_name' => 'Old Example Town']);

        $service('svcother', ServiceStatus::Published, ['title' => 'Service of another Coach']);

        // Read-only access in the states without service management (US6 scenario 3).
        foreach (['suspactive', 'deactivated', 'ineligible'] as $key) {
            CoachService::factory()->for($users[$key]->coachProfile()->firstOrFail(), 'profile')->published()
                ->create(['title' => 'Read-only service']);
        }
    }

    private function account(string $email, string $first, string $last): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'password' => Hash::make(self::PASSWORD),
            'status' => 'active',
        ]);
        UserProfile::factory()->for($user)->create(['first_name' => $first, 'last_name' => $last]);

        return $user;
    }

    /**
     * Generate a plain 640 × 640 JPEG (two colour bands, no metadata), prepare it with the R9 processor, store it as
     * a staged photo and attach it with a real profile save. Fails closed if any step rejects it.
     *
     * @param  array{int, int, int}  $rgb
     */
    private function attachGeneratedPhoto(User $user, CoachProfile $profile, array $rgb): void
    {
        $image = imagecreatetruecolor(640, 640);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]));
        imagefilledrectangle($image, 0, 400, 639, 639, (int) imagecolorallocate($image, 235, 235, 235));
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        $prepared = app(CoachPhotoProcessor::class)->prepare($bytes);
        if (! $prepared->accepted) {
            throw new RuntimeException('Browser-test fixtures: the generated photo was rejected; refused.');
        }

        $photo = app(CoachPhotoStore::class)->store(
            $user, (string) $prepared->bytes, (string) $prepared->mime, (int) $prepared->width, (int) $prepared->height,
        );

        app(UpdateCoachProfile::class)->handle($user, [
            'revision' => $profile->revision,
            'photo_id' => $photo->public_id,
        ]);
    }

    /**
     * The development allowlist configured by the launcher must be exactly the allowlisted fixture set, so a
     * journey's eligibility outcome is the one the fixture names.
     */
    private function assertAllowlistMatches(): void
    {
        $configured = array_filter(array_map(
            fn (string $email) => strtolower(trim($email)),
            explode(',', (string) config('brightpath.dev_coach_accounts')),
        ));
        $expected = [];
        foreach (self::ACCOUNTS as [$email, , , $allowlisted]) {
            if ($allowlisted) {
                $expected[] = strtolower($email);
            }
        }
        sort($configured);
        sort($expected);

        if ($configured !== $expected || config('brightpath.dev_coach_activation') !== true) {
            throw new RuntimeException('Browser-test fixtures: the development activation flag or allowlist does '.
                'not match the fixture set; refused.');
        }
    }
}
