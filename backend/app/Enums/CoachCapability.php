<?php

namespace App\Enums;

/**
 * The FR-079 capability rows enforced by the backend (data-model §7). The Learner workspace row needs no
 * Coach check, and the future discovery and booking rows have no Feature 002 capability (see
 * CoachAccess::eligibleForFutureDiscovery()).
 */
enum CoachCapability: string
{
    case StartOnboarding = 'start_onboarding';
    case ViewDraft = 'view_draft';
    case SaveDraft = 'save_draft';
    case ManageDraftPhoto = 'manage_draft_photo';
    case DiscardDraft = 'discard_draft';
    case Activate = 'activate';
    case ViewDashboard = 'view_dashboard';
    case ViewCompleteness = 'view_completeness';
    case ViewChecklist = 'view_checklist';
    case ViewVerification = 'view_verification';
    case ViewProfile = 'view_profile';
    case ViewPhoto = 'view_photo';
    case ViewStatus = 'view_status';
    case EditProfile = 'edit_profile';
    case ManageProfilePhoto = 'manage_profile_photo';
    case Pause = 'pause';
    case Deactivate = 'deactivate';
    case Resume = 'resume';
    case Reactivate = 'reactivate';
    // Feature 004 FR-006.
    case ViewServices = 'view_services';
    case ManageServices = 'manage_services';
    case PublishServices = 'publish_services';

    /** Eligibility-dependent rows, marked (E) in FR-079. */
    public function requiresEligibility(): bool
    {
        return in_array($this, [
            self::Activate, self::ViewDashboard, self::ViewCompleteness, self::ViewChecklist, self::ViewVerification,
            self::EditProfile, self::ManageProfilePhoto, self::Resume, self::Reactivate,
            self::ManageServices, self::PublishServices,
        ], true);
    }

    /** Voluntary lifecycle transitions (FR-080). */
    public function isLifecycleTransition(): bool
    {
        return in_array($this, [self::Pause, self::Deactivate, self::Resume, self::Reactivate], true);
    }
}
