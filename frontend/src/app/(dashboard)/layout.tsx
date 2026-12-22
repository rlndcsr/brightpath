import { DashboardShell } from "@/components/dashboard/DashboardShell";

// Signed-in area. Personal data is never server-rendered: it is fetched client-side and shown only after
// the backend confirms the session (FR-071).
export default function DashboardLayout({ children }: { children: React.ReactNode }) {
  // Coach service presentation prototype only (development server plus explicit opt-in): My Services becomes a link.
  // Production builds fold this to undefined, so the shell keeps My Services under Coming soon.
  const coachServicesHref = process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1" ? "/coach/services" : undefined;
  return <DashboardShell coachServicesHref={coachServicesHref}>{children}</DashboardShell>;
}
