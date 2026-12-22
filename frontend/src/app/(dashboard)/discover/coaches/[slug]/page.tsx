import type { Metadata } from "next";
import { notFound } from "next/navigation";

export const metadata: Metadata = {
  title: "Coach profile (prototype)",
  robots: { index: false, follow: false },
};

/**
 * Marketplace presentation prototype only (fictional data). Without the gate (development server AND
 * BRIGHTPATH_MARKETPLACE_PROTOTYPE=1) this route does not exist: it renders the 404 page. The condition is written
 * inline so production builds fold it to false and drop the prototype imports.
 */
export default async function PrototypeCoachProfilePage({ params }: { params: Promise<{ slug: string }> }) {
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { slug } = await params;
    const { findCoach } = await import("@/prototype/marketplace/fixtures");
    const coach = findCoach(slug);
    if (coach) {
      const { CoachProfilePrototype } = await import("@/prototype/marketplace/CoachProfilePrototype");
      return <CoachProfilePrototype coach={coach} />;
    }
  }
  notFound();
}
