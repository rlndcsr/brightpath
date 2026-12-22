import { DashboardShell } from "@/components/dashboard/DashboardShell";

// Signed-in area. Personal data is never server-rendered: it is fetched client-side and shown only after
// the backend confirms the session (FR-071).
export default function DashboardLayout({ children }: { children: React.ReactNode }) {
  // Marketplace presentation prototype only (development server plus explicit opt-in): My Services, My Bookings and
  // Bookings become links. Production builds fold this to undefined, so the shell keeps them under Coming soon.
  const prototypeLinks = process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1"
    ? { coachServices: "/coach/services", learnerBookings: "/bookings", coachBookings: "/coach/bookings" }
    : undefined;
  return <DashboardShell prototypeLinks={prototypeLinks}>{children}</DashboardShell>;
}
