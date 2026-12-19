import type { Metadata } from "next";
import { CoachOnboardingPage as CoachOnboardingView } from "@/components/coach/CoachOnboarding";

export const metadata: Metadata = {
  title: "Become a Coach",
  robots: { index: false, follow: false },
};

// Coach onboarding (Feature 002, US1 and US2; contracts/ui-routes.md §4). Signed-in only through the (dashboard)
// layout's RequireAuth; CoachGate admits only the backend-confirmed `none` and `draft` states. The draft is saved on
// the backend; nothing is kept in browser storage.
export default function CoachOnboardingPage() {
  return <CoachOnboardingView />;
}
