import type { Metadata } from "next";
import { ServicePreviewPage } from "@/components/services/ServicePreview";

export const metadata: Metadata = {
  title: "Service preview",
  robots: { index: false, follow: false },
};

// Feature 004: the owner's private preview of the saved service (FR-053 to FR-055). The page sets "Service not found"
// itself, because only the signed-in browser can read the service.
export default async function ServicePreviewRoute({ params }: PageProps<"/coach/services/[id]">) {
  const { id } = await params;
  return <ServicePreviewPage serviceId={id} />;
}
