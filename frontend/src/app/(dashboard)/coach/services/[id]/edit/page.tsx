import type { Metadata } from "next";
import { notFound } from "next/navigation";

export const metadata: Metadata = {
  title: "Edit service (prototype)",
  robots: { index: false, follow: false },
};

/** Coach service PRESENTATION PROTOTYPE: simulated editing of a sample service. Gated like My Services; otherwise the 404 page. */
export default async function PrototypeEditServicePage({ params }: { params: Promise<{ id: string }> }) {
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { id } = await params;
    const { ServiceEditorPrototype } = await import("@/prototype/marketplace/ServiceEditorPrototype");
    return <ServiceEditorPrototype serviceId={id} />;
  }
  notFound();
}
