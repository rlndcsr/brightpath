import type { Metadata } from "next";
import { CoachDashboard } from "@/components/coach/CoachDashboard";

export const metadata: Metadata = {
  title: "Coach Dashboard",
  robots: { index: false, follow: false },
};

// Coach workspace overview (Feature 002 exploratory UI, pre-specification). Signed-in only through the (dashboard)
// layout's RequireAuth; shows session-only data and grants no Coach role or capability.
export default function CoachDashboardPage() {
  return <CoachDashboard />;
}
