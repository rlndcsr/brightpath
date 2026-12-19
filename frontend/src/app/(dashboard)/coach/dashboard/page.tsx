import type { Metadata } from "next";
import { CoachDashboardPage as CoachDashboardView } from "@/components/coach/CoachDashboard";

export const metadata: Metadata = {
  title: "Coach Dashboard",
  robots: { index: false, follow: false },
};

// Coach Dashboard (Feature 002; interim view in Increment 2, contracts/ui-routes.md §2.1). Signed-in only through the
// (dashboard) layout's RequireAuth; CoachGate admits only the backend-confirmed Active and Paused states.
export default function CoachDashboardPage() {
  return <CoachDashboardView />;
}
