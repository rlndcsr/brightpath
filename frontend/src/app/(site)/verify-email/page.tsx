import type { Metadata } from "next";
import { VerifyEmailView } from "@/components/verification/VerifyEmailView";

// The link carries a one-time token in the URL fragment (Feature 003 TC-1): keep the page out of search indexes and
// never send this address as a referrer.
export const metadata: Metadata = {
  title: "Verify your email",
  robots: { index: false, follow: false },
  referrer: "no-referrer",
};

export default function VerifyEmailPage() {
  return <VerifyEmailView />;
}
