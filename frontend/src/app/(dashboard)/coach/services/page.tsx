import type { Metadata } from "next";
import { MyServicesPage } from "@/components/services/MyServices";

export const metadata: Metadata = {
  title: "My Services",
  robots: { index: false, follow: false },
};

// The Coach's own services (Feature 004). Signed-in only through the (dashboard) layout's RequireAuth; CoachGate admits
// every backend-confirmed state that has a Coach profile. Real data in every environment; no prototype setting applies.
export default function MyServicesRoute() {
  return <MyServicesPage />;
}
