import type { Metadata } from "next";
import { CoachOnboarding } from "@/components/coach/CoachOnboarding";

export const metadata: Metadata = {
  title: "Become a Coach",
  robots: { index: false, follow: false },
};

// UI-only prototype for stakeholder review (Feature 002, pre-specification). Signed-in only through the
// (dashboard) layout's RequireAuth; nothing on this page is saved or sent to the backend.
export default function CoachOnboardingPage() {
  return <CoachOnboarding />;
}
