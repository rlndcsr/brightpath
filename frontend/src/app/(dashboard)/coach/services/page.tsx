import type { Metadata } from "next";
import { notFound } from "next/navigation";

export const metadata: Metadata = {
  title: "My Services (prototype)",
  robots: { index: false, follow: false },
};

/**
 * Coach service PRESENTATION PROTOTYPE: My Services (fictional sample services; nothing is published or saved).
 * `?view=empty` shows the first-time state. Same gate as the marketplace prototype; without it, the 404 page.
 * The Coach workspace check (CoachGate: Active and Paused only) still applies inside.
 */
export default async function PrototypeServicesPage({ searchParams }: { searchParams: Promise<{ view?: string | string[] }> }) {
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { view } = await searchParams;
    const { MyServicesPrototype } = await import("@/prototype/marketplace/MyServicesPrototype");
    return <MyServicesPrototype empty={view === "empty"} />;
  }
  notFound();
}
