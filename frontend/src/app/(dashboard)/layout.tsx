import { DashboardShell } from "@/components/dashboard/DashboardShell";

// Signed-in area. Personal data is never server-rendered: it is fetched client-side and shown only after
// the backend confirms the session (FR-071).
export default function DashboardLayout({ children }: { children: React.ReactNode }) {
  return <DashboardShell>{children}</DashboardShell>;
}
