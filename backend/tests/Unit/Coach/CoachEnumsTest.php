<?php

namespace Tests\Unit\Coach;

use App\Coach\Support\FailClosedEnum;
use App\Enums\ActivationBasis;
use App\Enums\CoachActorType;
use App\Enums\CoachCapability;
use App\Enums\CoachLanguage;
use App\Enums\CoachLifecycleStatus;
use App\Enums\CoachPhotoState;
use App\Enums\CoachState;
use App\Enums\CoachStatusEvent;
use App\Enums\LearningArea;
use App\Enums\ParticipationStatus;
use App\Enums\RestrictionReasonCategory;
use App\Enums\VerificationType;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Data-model §5 and contracts §8: every value set is exact, and unknown stored values fail closed.
 */
class CoachEnumsTest extends TestCase
{
    /**
     * @return array<string, array{class-string<\BackedEnum>, list<string>}>
     */
    public static function valueSets(): array
    {
        return [
            'participation' => [ParticipationStatus::class, ['active', 'paused', 'deactivated']],
            'lifecycle' => [CoachLifecycleStatus::class, ['active', 'paused', 'deactivated', 'suspended']],
            'state' => [CoachState::class, ['none', 'draft', 'active', 'paused', 'deactivated', 'suspended', 'ineligible']],
            // Feature 003 FR-050 (supersedes F002 FR-085, FR-104 for the value set): a third, local basis.
            'basis' => [ActivationBasis::class, ['development', 'production', 'local_standard']],
            'photo' => [CoachPhotoState::class, ['pending', 'staged', 'attached', 'discarded']],
            'event' => [CoachStatusEvent::class, ['activated', 'paused', 'resumed', 'deactivated', 'reactivated', 'restricted', 'restriction_lifted']],
            'actor' => [CoachActorType::class, ['owner', 'administrator', 'system']],
            'reason' => [RestrictionReasonCategory::class, ['safety', 'security', 'fraud', 'eligibility', 'policy']],
            'verification' => [VerificationType::class, ['identity', 'credential', 'mobile', 'financial']],
            'learning areas (contracts §8.2)' => [LearningArea::class, ['academics', 'technology', 'languages', 'creative_skills', 'career_business', 'gaming_hobbies']],
            'languages (contracts §8.1)' => [CoachLanguage::class, ['fil', 'ceb', 'hil', 'ilo', 'war', 'pam', 'bik', 'pag', 'en', 'cmn', 'ja', 'ko', 'es', 'fr', 'de', 'ar']],
        ];
    }

    /**
     * @param  class-string<\BackedEnum>  $enum
     * @param  list<string>  $values
     */
    #[DataProvider('valueSets')]
    public function test_value_sets_are_exact(string $enum, array $values): void
    {
        $this->assertSame($values, array_column($enum::cases(), 'value'));
    }

    public function test_the_capability_rows_are_exactly_the_backend_enforced_fr_079_rows(): void
    {
        $this->assertSame([
            'start_onboarding', 'view_draft', 'save_draft', 'manage_draft_photo', 'discard_draft', 'activate',
            'view_dashboard', 'view_completeness', 'view_checklist', 'view_verification', 'view_profile', 'view_photo',
            'view_status', 'edit_profile', 'manage_profile_photo', 'pause', 'deactivate', 'resume', 'reactivate',
            'view_services', 'manage_services', 'publish_services',
        ], array_column(CoachCapability::cases(), 'value'));

        $eligibilityDependent = array_values(array_filter(CoachCapability::cases(), fn (CoachCapability $c) => $c->requiresEligibility()));
        $this->assertSame([
            CoachCapability::Activate, CoachCapability::ViewDashboard, CoachCapability::ViewCompleteness,
            CoachCapability::ViewChecklist, CoachCapability::ViewVerification, CoachCapability::EditProfile,
            CoachCapability::ManageProfilePhoto, CoachCapability::Resume, CoachCapability::Reactivate,
            CoachCapability::ManageServices, CoachCapability::PublishServices,
        ], $eligibilityDependent);
    }

    public function test_catalog_labels_match_the_contract(): void
    {
        $this->assertSame('Mandarin Chinese', CoachLanguage::MandarinChinese->label());
        $this->assertSame('Kapampangan', CoachLanguage::Kapampangan->label());
        $this->assertSame('Career & Business', LearningArea::CareerBusiness->label());
        $this->assertSame('Gaming & Hobbies', LearningArea::GamingHobbies->label());
        $this->assertCount(16, CoachLanguage::codes());
        $this->assertCount(6, LearningArea::codes());
    }

    public function test_derived_helpers(): void
    {
        $this->assertSame(CoachLifecycleStatus::Paused, ParticipationStatus::Paused->lifecycleStatus());
        $this->assertFalse(CoachState::None->hasProfile());
        $this->assertFalse(CoachState::Draft->hasProfile());
        $this->assertTrue(CoachState::Ineligible->hasProfile());
        $this->assertTrue(CoachPhotoState::Staged->isRetrievable());
        $this->assertTrue(CoachPhotoState::Attached->isRetrievable());
        $this->assertFalse(CoachPhotoState::Pending->isRetrievable());
        $this->assertFalse(CoachPhotoState::Discarded->isRetrievable());
        $this->assertSame('not_verified', VerificationType::STATUS);
    }

    public function test_unknown_stored_values_read_as_null_and_never_as_a_real_case(): void
    {
        $model = new class extends Model {};

        foreach ([ParticipationStatus::class, CoachPhotoState::class, ActivationBasis::class] as $enum) {
            $cast = new FailClosedEnum($enum);

            foreach (['archived', 'ACTIVE', ' active', '', 'verified', '1'] as $stored) {
                $this->assertNull($cast->get($model, 'status', $stored, []), "{$enum}: {$stored}");
            }

            $this->assertNull($cast->get($model, 'status', null, []));
            $this->assertNull($cast->get($model, 'status', ['active'], []));
        }

        $this->assertSame(ParticipationStatus::Active, (new FailClosedEnum(ParticipationStatus::class))->get($model, 'status', 'active', []));
    }

    public function test_only_enum_cases_or_exact_values_can_be_written(): void
    {
        $model = new class extends Model {};
        $cast = new FailClosedEnum(ParticipationStatus::class);

        $this->assertSame('paused', $cast->set($model, 'status', ParticipationStatus::Paused, []));
        $this->assertSame('paused', $cast->set($model, 'status', 'paused', []));
        $this->assertNull($cast->set($model, 'status', null, []));

        foreach (['archived', 'Paused', CoachPhotoState::Staged] as $bad) {
            try {
                $cast->set($model, 'status', $bad, []);
                $this->fail('An unsupported value was accepted.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
