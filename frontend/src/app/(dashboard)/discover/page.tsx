import type { Metadata } from "next";
import { DiscoverView } from "@/components/dashboard/DiscoverView";

export const metadata: Metadata = {
  title: "Discover Coaches",
  robots: { index: false, follow: false },
};

export default function DiscoverPage() {
  return <DiscoverView />;
}
