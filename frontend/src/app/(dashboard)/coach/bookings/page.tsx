import type { Metadata } from "next";
import { notFound } from "next/navigation";

export const metadata: Metadata = {
  title: "Booking Requests (prototype)",
  robots: { index: false, follow: false },
};

/**
 * Booking management PRESENTATION PROTOTYPE: the Coach's Booking Requests (fictional Learners; every action simulated).
 * CoachGate still admits only Active and Paused Coaches. Same gate as the marketplace prototype; without it, the 404 page.
 */
export default async function PrototypeCoachBookingsPage() {
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { CoachBookingsPrototype } = await import("@/prototype/marketplace/CoachBookingsPrototype");
    return <CoachBookingsPrototype />;
  }
  notFound();
}
