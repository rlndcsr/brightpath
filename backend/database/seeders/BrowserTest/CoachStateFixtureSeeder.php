<?php

namespace Database\Seeders\BrowserTest;

use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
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
 * it is a controlled fixture, not an operational tool (FR-106, TR-028). Increment 2 states only; extended in T079
 * (Increment 3) and T088 (Increment 4).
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
    ];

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

        $this->command?->info('Browser-test fixtures seeded: '.count(self::ACCOUNTS).' fictional accounts.');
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
