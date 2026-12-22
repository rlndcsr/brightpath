import type { Metadata } from "next";
import { CoachDashboardPage as CoachDashboardView } from "@/components/coach/CoachDashboard";

export const metadata: Metadata = {
  title: "Coach Dashboard",
  robots: { index: false, follow: false },
};

// Coach Dashboard (Feature 002; GET /dashboard integration since Increment 3, contracts/ui-routes.md §5). Signed-in only through the
// (dashboard) layout's RequireAuth; CoachGate admits only the backend-confirmed Active and Paused states.
export default function CoachDashboardPage() {
  // Coach service presentation prototype only (development server plus explicit opt-in): Create a Service becomes a
  // link to it. Otherwise, and in every production build, the action stays "Coming soon".
  const createServiceHref = process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1" ? "/coach/services/new" : undefined;
  return <CoachDashboardView createServiceHref={createServiceHref} />;
}
