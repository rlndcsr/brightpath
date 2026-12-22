import type { Metadata } from "next";
import { notFound } from "next/navigation";

export const metadata: Metadata = {
  title: "Service preview (prototype)",
  robots: { index: false, follow: false },
};

/** Coach service PRESENTATION PROTOTYPE: preview of one sample service. Gated like My Services; otherwise the 404 page. */
export default async function PrototypeServicePreviewPage({ params }: { params: Promise<{ id: string }> }) {
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { id } = await params;
    const { ServicePreviewPrototype } = await import("@/prototype/marketplace/ServicePreview");
    return <ServicePreviewPrototype serviceId={id} />;
  }
  notFound();
}
