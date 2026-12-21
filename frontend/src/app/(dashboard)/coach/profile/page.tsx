import type { Metadata } from "next";
import { CoachProfilePageView } from "@/components/coach/CoachProfilePage";

export const metadata: Metadata = {
  title: "My Coach Profile",
  robots: { index: false, follow: false },
};

// Professional profile (Feature 002, Increment 3; contracts/ui-routes.md §6). Signed-in only through the (dashboard)
// layout's RequireAuth; CoachGate admits every backend-confirmed state that has a Coach profile.
export default function CoachProfileRoute() {
  return <CoachProfilePageView />;
}
