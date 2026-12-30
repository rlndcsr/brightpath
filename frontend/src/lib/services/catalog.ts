import type { AvailabilityReason, DeliveryFormat, ExperienceLevel, ServiceStatus } from "@/lib/api";

// Service options and wording (Feature 004 FR-009, FR-052). A typed copy for display and immediate feedback only: the
// backend validates every value against its own rules.

export const LEVELS: readonly { code: ExperienceLevel; label: string }[] = [
  { code: "beginner", label: "Beginner" },
  { code: "intermediate", label: "Intermediate" },
  { code: "advanced", label: "Advanced" },
  { code: "all_levels", label: "All Levels" },
];

export const FORMATS: readonly { code: DeliveryFormat; label: string; long: string }[] = [
  { code: "online", label: "Online", long: "Online" },
  { code: "face_to_face", label: "Face-to-face", long: "Face-to-face" },
  { code: "both", label: "Both", long: "Online or face-to-face" },
];

export const DURATIONS = [30, 45, 60, 90, 120] as const;

export const LIMITS = {
  title: { min: 5, max: 80 },
  description: { min: 40, max: 2000 },
  skills: { max: 8 },
  skill: { min: 2, max: 50 },
  outcomes: { max: 5 },
  outcome: { min: 5, max: 200 },
  preparation: { max: 1000 },
} as const;

export const STATUS_LABEL: Record<ServiceStatus, string> = {
  draft: "Draft",
  published: "Published",
  unpublished: "Unpublished",
  archived: "Archived",
};

export const levelLabel = (code: ExperienceLevel | "" | null) => LEVELS.find((l) => l.code === code)?.label ?? "";
export const formatLabel = (code: DeliveryFormat | "" | null) => FORMATS.find((f) => f.code === code)?.long ?? "";
export const needsLocation = (code: DeliveryFormat | "" | null) => code === "face_to_face" || code === "both";
export const formatMinutes = (minutes: number) => `${minutes} minutes`;

/** Shown wherever a Published service could be taken as findable or bookable (FR-042, FR-052). */
export const NOT_DISCOVERABLE = "Learners can't find or book services on BrightPath yet.";

/** Why a service is not available now. The words never say when, or that, this will change (FR-007). */
export const REASON_TEXT: Record<AvailabilityReason, string> = {
  coach_suspended: "Your Coach profile is suspended.",
  coach_deactivated: "Your Coach profile is deactivated.",
  coach_unavailable: "Coach features are currently unavailable for your account.",
  coach_paused: "Your Coach participation is paused.",
  restricted: "This service is restricted.",
  not_published: "It isn't published.",
  outdated_learning_area: "Its learning area is no longer on your Coach profile. Add the area to your profile again, or choose another one.",
  outdated_location: "Its location is no longer supported. Choose another location, or change the format to Online.",
  location_unavailable: "Its location can't be checked right now. Try again later.",
  incomplete: "Some details needed for publishing are missing.",
};
