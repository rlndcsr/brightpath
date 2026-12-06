import type { Metadata } from "next";
import Link from "next/link";
import { ComingSoon } from "@/components/ComingSoon";

export const metadata: Metadata = { title: "Terms of Service" };

export default function TermsPage() {
  return (
    <ComingSoon
      title={<>Terms of <em className="font-semibold">Service</em></>}
      actions={
        <>
          <Link href="/signup" className="btn btn-primary pr-9">Back to Sign Up</Link>
          <Link href="/" className="btn btn-secondary ring-1 ring-navy/10">Back to Home</Link>
        </>
      }
    >
      BrightPath&apos;s Terms of Service haven&apos;t been published yet. Accounts aren&apos;t available in this preview.
    </ComingSoon>
  );
}
