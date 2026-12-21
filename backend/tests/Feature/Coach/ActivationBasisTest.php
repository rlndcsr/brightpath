<?php

namespace Tests\Feature\Coach;

use App\Coach\Actions\ActivateCoach;
use App\Coach\Actions\ChangeParticipation;
use App\Coach\Actions\CreateOnboardingDraft;
use App\Coach\Actions\SaveOnboardingDraft;
use App\Coach\Actions\UpdateCoachProfile;
use App\Coach\CoachException;
use App\Coach\CoachRestrictionService;
use App\Enums\ActivationBasis;
use App\Enums\CoachActorType;
use App\Enums\CoachCapability;
use App\Enums\CoachState;
use App\Enums\RestrictionReasonCategory;
use App\Models\CoachOnboardingDraft;
use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\Finder\Finder;
use Tests\Concerns\InteractsWithAuthApi;
use Tests\Concerns\InteractsWithCoach;
use Tests\TestCase;

/**
 * The activation basis is written once, at activation (research R8; data-model §9; M-14, M-15).
 *
 * Application enforcement only: the column is not fillable, the model's updating hook throws when it is dirty, and
 * no Coach code writes Coach tables through the query builder (which would bypass model events). The scan below
 * proves the last point for the application code; direct SQL is outside the application's control and is not
 * claimed to be prevented.
 */
class ActivationBasisTest extends TestCase
{
    use InteractsWithAuthApi, InteractsWithCoach, RefreshDatabase;

    /** The Coach tables (data-model §3). */
    private const TABLES = ['coach_photos', 'coach_profiles', 'coach_profile_languages', 'coach_profile_learning_areas',
        'coach_profile_skills', 'coach_onboarding_drafts', 'coach_status_events'];

    /** The Coach models and the relations that reach Coach tables. */
    private const MODEL_PATTERN = '(?:CoachPhoto|CoachProfile|CoachProfileLanguage|CoachProfileLearningArea|CoachProfileSkill|CoachOnboardingDraft|CoachStatusEvent)';

    private const RELATION_PATTERN = '(?:languages|learningAreas|skills|statusEvents|photo|coachProfile|coachOnboardingDraft|coachPhotos)';

    /** Query-builder write methods (they bypass model events). */
    private const WRITE_PATTERN = '(?:update|updateOrInsert|upsert|insert|insertGetId|insertOrIgnore|insertUsing|delete|forceDelete|increment|decrement|incrementEach|decrementEach|truncate)';

    /** Calls that end a builder chain and return models or collections; writes after them are Eloquent writes. */
    private const FETCH_PATTERN = '(?:get|first|firstOrFail|sole|find|findOrFail|all|each|map|refresh|fresh|cursor|lazy)';

    private function basisOf(User $user): string
    {
        return DB::table('coach_profiles')->where('user_id', $user->id)->value('activation_basis');
    }

    private function profileOf(User $user): CoachProfile
    {
        return CoachProfile::query()->where('user_id', $user->id)->firstOrFail();
    }

    // ─── Behaviour: every application path leaves the basis unchanged ───────

    public function test_every_application_path_after_activation_leaves_the_basis_unchanged(): void
    {
        $user = $this->makeCompleteDraft();
        $draft = $user->coachOnboardingDraft()->firstOrFail();
        $this->app->make(ActivateCoach::class)->handle($user, ['draft_id' => $draft->public_id, 'revision' => $draft->revision]);
        $this->assertSame(ActivationBasis::Development->value, $this->basisOf($user));

        $paths = [
            'profile save' => fn () => $this->app->make(UpdateCoachProfile::class)->handle($user, [
                'revision' => $this->profileOf($user)->revision, 'fields' => ['headline' => 'Updated coach headline'],
            ]),
            'profile save with a basis key' => fn () => $this->app->make(UpdateCoachProfile::class)->handle($user, [
                'revision' => $this->profileOf($user)->revision, 'activation_basis' => 'production',
            ]),
            'pause' => fn () => $this->app->make(ChangeParticipation::class)->handle($user, CoachCapability::Pause, ['status_revision' => $this->profileOf($user)->status_revision]),
            'resume' => fn () => $this->app->make(ChangeParticipation::class)->handle($user, CoachCapability::Resume, ['status_revision' => $this->profileOf($user)->status_revision]),
            'deactivate' => fn () => $this->app->make(ChangeParticipation::class)->handle($user, CoachCapability::Deactivate, []),
            'reactivate' => fn () => $this->app->make(ChangeParticipation::class)->handle($user, CoachCapability::Reactivate, ['status_revision' => $this->profileOf($user)->status_revision]),
            'restrict' => fn () => $this->app->make(CoachRestrictionService::class)->apply($this->profileOf($user), RestrictionReasonCategory::Policy, CoachActorType::Administrator),
            'lift' => fn () => $this->app->make(CoachRestrictionService::class)->lift($this->profileOf($user), CoachActorType::Administrator),
            'draft create' => fn () => $this->app->make(CreateOnboardingDraft::class)->handle($user),
            'draft save' => fn () => $this->app->make(SaveOnboardingDraft::class)->handle($user, ['draft_id' => $draft->public_id, 'revision' => 1, 'step' => 1]),
            'repeat activation' => fn () => $this->app->make(ActivateCoach::class)->handle($user, ['draft_id' => $draft->public_id, 'revision' => 1]),
        ];

        foreach ($paths as $path => $call) {
            try {
                $call();
            } catch (CoachException|ValidationException) {
                // Refused paths must leave it unchanged too.
            }

            $this->assertSame(ActivationBasis::Development->value, $this->basisOf($user), $path);
        }
    }

    public function test_the_status_request_leaves_the_basis_unchanged_and_never_returns_it(): void
    {
        $user = $this->signedInCoach(CoachState::Active);

        $response = $this->getJson('/api/v1/coach')->assertOk();

        $this->assertStringNotContainsString('activation_basis', $response->getContent());
        $this->assertStringNotContainsString('development', $response->getContent());
        $this->assertSame(ActivationBasis::Development->value, $this->basisOf($user));
    }

    public function test_an_eloquent_change_of_the_basis_throws_and_mass_assignment_ignores_it(): void
    {
        $user = $this->makeCoach(CoachState::Active);
        $profile = $this->profileOf($user);

        $profile->fill(['activation_basis' => 'production', 'headline' => 'Filled headline']);
        $this->assertSame(ActivationBasis::Development, $profile->activation_basis, 'Not fillable.');

        $profile->activation_basis = ActivationBasis::Production;
        try {
            $profile->save();
            $this->fail('Expected the updating hook to throw.');
        } catch (LogicException) {
            // Expected.
        }

        $this->assertSame(ActivationBasis::Development->value, $this->basisOf($user));
    }

    // ─── Code scan: no query-builder writes to Coach tables ──────────────────

    /**
     * The statements of every application PHP file that can touch Coach tables: app/Coach, the Coach HTTP layer,
     * the Coach console commands and the models.
     *
     * @return array<string, list<string>> file => statements
     */
    private function applicationStatements(): array
    {
        $finder = Finder::create()->files()->name('*.php')->in(app_path())
            ->path('/^(Coach|Http\/(Controllers\/Api\/V1|Requests|Resources)\/Coach|Console\/Commands|Models)\//');

        $statements = [];
        foreach ($finder as $file) {
            $statements[str_replace('\\', '/', $file->getRelativePathname())] = self::statements($file->getContents());
        }

        return $statements;
    }

    /**
     * Split PHP code into statements with comments removed and whitespace collapsed.
     *
     * @return list<string>
     */
    private static function statements(string $code): array
    {
        $text = '';
        foreach (\PhpToken::tokenize($code) as $token) {
            if (! $token->is([T_COMMENT, T_DOC_COMMENT])) {
                $text .= $token->text;
            }
        }

        return array_values(array_filter(array_map(
            fn (string $statement) => trim(preg_replace('/\s+/', ' ', $statement)),
            preg_split('/;|\{|\}/', $text),
        )));
    }

    /**
     * Whether a statement writes a Coach table through the query builder (or raw SQL).
     */
    private static function isQueryBuilderWrite(string $statement): bool
    {
        $tables = implode('|', self::TABLES);

        if (preg_match('/DB::(update|insert|delete|statement|unprepared)\s*\(.*\b('.$tables.')\b/i', $statement)) {
            return true;
        }

        $starts = [
            '/DB::table\(\s*[\'"](?:'.$tables.')[\'"]\s*\)/',
            '/\b'.self::MODEL_PATTERN.'::(?:query|where\w*|whereKey|orderBy\w*|latest|oldest|withTrashed)\s*\(/',
            '/->'.self::RELATION_PATTERN.'\(\s*\)/',
        ];

        foreach ($starts as $start) {
            if (! preg_match($start, $statement, $match, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $chain = substr($statement, $match[0][1]);
            if (! preg_match('/->'.self::WRITE_PATTERN.'\s*\(/', $chain, $write, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            $beforeWrite = substr($chain, 0, $write[0][1]);
            if (! preg_match('/->'.self::FETCH_PATTERN.'\s*(\(|->)/', $beforeWrite)) {
                return true;
            }
        }

        return false;
    }

    public function test_the_scan_recognizes_query_builder_writes(): void
    {
        $flagged = [
            "DB::table('coach_profiles')->where('id', 1)->update(['activation_basis' => 'production'])",
            "CoachProfile::query()->whereKey(1)->update(['participation_status' => 'active'])",
            'CoachProfile::where(\'user_id\', 1)->increment(\'revision\')',
            "DB::table('coach_status_events')->insert([])",
            "CoachStatusEvent::query()->where('id', 1)->delete()",
            "DB::table('coach_photos')->where('id', 1)->update(['state' => 'discarded'])",
            'CoachPhoto::query()->whereKey(1)->delete()',
            '$profile->languages()->delete()',
            '$profile->skills()->where(\'position\', 1)->update([\'name\' => \'x\'])',
            "DB::update('update coach_profiles set activation_basis = ?', ['production'])",
        ];
        $allowed = [
            '$profile->save()',
            '$profile->languages()->create([\'language\' => \'en\', \'position\' => 0])',
            '$profile->languages()->get()->each->delete()',
            "CoachProfile::query()->where('user_id', 1)->lockForUpdate()->first()",
            "DB::table('coach_profiles')->where('photo_id', 1)->exists()",
            "DB::table('users')->where('id', 1)->update(['status' => 'active'])",
            '$draft->delete()',
        ];

        foreach ($flagged as $statement) {
            $this->assertTrue(self::isQueryBuilderWrite($statement), $statement);
        }
        foreach ($allowed as $statement) {
            $this->assertFalse(self::isQueryBuilderWrite($statement), $statement);
        }
    }

    public function test_no_application_code_writes_coach_tables_through_the_query_builder(): void
    {
        $statements = $this->applicationStatements();
        $this->assertArrayHasKey('Coach/Actions/ActivateCoach.php', $statements, 'The scan must cover the actions.');
        $this->assertArrayHasKey('Coach/CoachRestrictionService.php', $statements);

        $violations = [];
        foreach ($statements as $file => $fileStatements) {
            foreach ($fileStatements as $statement) {
                if (self::isQueryBuilderWrite($statement)) {
                    $violations[] = "{$file}: {$statement}";
                }
            }
        }

        $this->assertSame([], $violations,
            "Coach tables are written only through Eloquent model operations (data-model §1, §9; research R8):\n".implode("\n", $violations));
    }

    // ─── Feature 003: the local_standard basis (TR-016, FR-050, SPR-011) ─────

    public function test_a_local_standard_basis_is_recorded_by_activation_and_left_unchanged_by_every_path(): void
    {
        $user = $this->giveVerificationEvidence($this->makeCoachAccount());
        CoachOnboardingDraft::factory()->for($user)->complete()->create();
        $this->enableLocalStandardActivation();
        $draft = $user->coachOnboardingDraft()->firstOrFail();
        $this->app->make(ActivateCoach::class)->handle($user, ['draft_id' => $draft->public_id, 'revision' => $draft->revision]);
        $this->assertSame(ActivationBasis::LocalStandard->value, $this->basisOf($user));
        $this->assertSame([ActivationBasis::LocalStandard->value], DB::table('coach_status_events')->pluck('activation_basis')->all());

        $paths = [
            'profile save with a basis key' => fn () => $this->app->make(UpdateCoachProfile::class)->handle($user, [
                'revision' => $this->profileOf($user)->revision, 'activation_basis' => 'production',
            ]),
            'pause' => fn () => $this->app->make(ChangeParticipation::class)->handle($user, CoachCapability::Pause, ['status_revision' => $this->profileOf($user)->status_revision]),
            'resume' => fn () => $this->app->make(ChangeParticipation::class)->handle($user, CoachCapability::Resume, ['status_revision' => $this->profileOf($user)->status_revision]),
            'deactivate' => fn () => $this->app->make(ChangeParticipation::class)->handle($user, CoachCapability::Deactivate, []),
            'reactivate' => fn () => $this->app->make(ChangeParticipation::class)->handle($user, CoachCapability::Reactivate, ['status_revision' => $this->profileOf($user)->status_revision]),
            'restrict' => fn () => $this->app->make(CoachRestrictionService::class)->apply($this->profileOf($user), RestrictionReasonCategory::Policy, CoachActorType::Administrator),
            'lift' => fn () => $this->app->make(CoachRestrictionService::class)->lift($this->profileOf($user), CoachActorType::Administrator),
            'fictional pathway enabled too' => fn () => $this->enableCoachActivation($user),
            'repeat activation' => fn () => $this->app->make(ActivateCoach::class)->handle($user, ['draft_id' => $draft->public_id, 'revision' => 1]),
        ];

        foreach ($paths as $path => $call) {
            try {
                $call();
            } catch (CoachException|ValidationException) {
                // Refused paths must leave it unchanged too.
            }

            $this->assertSame(ActivationBasis::LocalStandard->value, $this->basisOf($user), $path);
        }
    }

    public function test_a_local_standard_basis_cannot_be_changed_through_eloquent_and_is_never_returned(): void
    {
        $user = $this->makeStandardCoach(CoachState::Active, ['password' => static::PASSWORD]);
        $this->signIn($user->email)->assertOk();

        foreach (['/api/v1/coach', '/api/v1/coach/profile', '/api/v1/coach/dashboard'] as $uri) {
            $content = $this->api('GET', $uri)->assertOk()->getContent();
            $this->assertStringNotContainsString('activation_basis', $content, $uri);
            $this->assertStringNotContainsString('local_standard', $content, $uri);
        }

        $profile = $this->profileOf($user);
        $profile->activation_basis = ActivationBasis::Development;
        try {
            $profile->save();
            $this->fail('Expected the updating hook to throw.');
        } catch (LogicException) {
            // Expected: no conversion between bases (FR-050).
        }
        $this->assertSame(ActivationBasis::LocalStandard->value, $this->basisOf($user));
    }
}
