import type { Metadata } from "next";
import { DiscoverView } from "@/components/dashboard/DiscoverView";

export const metadata: Metadata = {
  title: "Discover Coaches",
  robots: { index: false, follow: false },
};

export default async function DiscoverPage() {
  // Marketplace presentation prototype gate (fictional data): development server AND an explicit opt-in, both checked
  // inline so a production build folds the condition to false and never includes the prototype modules. Default off:
  // the accepted placeholder below is what everyone else sees.
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { DiscoverPrototype } = await import("@/prototype/marketplace/DiscoverPrototype");
    return <DiscoverPrototype />;
  }
  return <DiscoverView />;
}
