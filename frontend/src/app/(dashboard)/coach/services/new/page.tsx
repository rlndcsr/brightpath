import type { Metadata } from "next";
import { ServiceEditorPage } from "@/components/services/ServiceEditor";

export const metadata: Metadata = {
  title: "Create a service",
  robots: { index: false, follow: false },
};

// Feature 004: opening this page creates nothing (FR-018).
export default function NewServiceRoute() {
  return <ServiceEditorPage />;
}
