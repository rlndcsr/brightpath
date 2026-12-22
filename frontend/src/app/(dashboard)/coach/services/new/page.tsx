import type { Metadata } from "next";
import { notFound } from "next/navigation";

export const metadata: Metadata = {
  title: "Create a service (prototype)",
  robots: { index: false, follow: false },
};

/** Coach service PRESENTATION PROTOTYPE: simulated service creation. Gated like My Services; otherwise the 404 page. */
export default async function PrototypeNewServicePage() {
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { ServiceEditorPrototype } = await import("@/prototype/marketplace/ServiceEditorPrototype");
    return <ServiceEditorPrototype />;
  }
  notFound();
}
