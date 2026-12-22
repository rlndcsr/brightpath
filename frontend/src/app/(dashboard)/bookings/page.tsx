import type { Metadata } from "next";
import { notFound } from "next/navigation";

export const metadata: Metadata = {
  title: "My Bookings (prototype)",
  robots: { index: false, follow: false },
};

/**
 * Booking management PRESENTATION PROTOTYPE: the Learner's My Bookings (fictional bookings; every action simulated).
 * Signed-in only through the (dashboard) layout. Same gate as the marketplace prototype; without it, the 404 page.
 */
export default async function PrototypeLearnerBookingsPage() {
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { LearnerBookingsPrototype } = await import("@/prototype/marketplace/LearnerBookingsPrototype");
    return <LearnerBookingsPrototype />;
  }
  notFound();
}
