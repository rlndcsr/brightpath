import type { Metadata } from "next";
import { notFound } from "next/navigation";

export const metadata: Metadata = {
  title: "Request a session (prototype)",
  robots: { index: false, follow: false },
};

/**
 * Marketplace presentation prototype only: a simulated session request (fictional data; nothing is sent, booked, paid
 * or stored). Same gate as the profile route; without it this route renders the 404 page.
 */
export default async function PrototypeRequestPage({
  params,
  searchParams,
}: {
  params: Promise<{ slug: string }>;
  searchParams: Promise<{ service?: string | string[] }>;
}) {
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { slug } = await params;
    const { service } = await searchParams;
    const { findCoach } = await import("@/prototype/marketplace/fixtures");
    const coach = findCoach(slug);
    if (coach) {
      const { RequestPrototype } = await import("@/prototype/marketplace/RequestPrototype");
      return <RequestPrototype coach={coach} initialService={typeof service === "string" ? service : undefined} />;
    }
  }
  notFound();
}
