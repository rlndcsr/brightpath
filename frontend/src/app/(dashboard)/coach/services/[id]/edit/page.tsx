import type { Metadata } from "next";
import { ServiceEditorPage } from "@/components/services/ServiceEditor";

export const metadata: Metadata = {
  title: "Edit service",
  robots: { index: false, follow: false },
};

// Feature 004: the same editor as creation (FR-058).
export default async function EditServiceRoute({ params }: PageProps<"/coach/services/[id]/edit">) {
  const { id } = await params;
  return <ServiceEditorPage serviceId={id} />;
}
