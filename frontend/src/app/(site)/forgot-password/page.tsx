import type { Metadata } from "next";
import Link from "next/link";
import { ComingSoon } from "@/components/ComingSoon";

export const metadata: Metadata = { title: "Forgot Password" };

export default function ForgotPasswordPage() {
  return (
    <ComingSoon
      title={<>Forgot <em className="font-semibold">Password</em></>}
      actions={
        <>
          <Link href="/login" className="btn btn-primary pr-9">Back to Sign In</Link>
          <Link href="/" className="btn btn-secondary ring-1 ring-navy/10">Back to Home</Link>
        </>
      }
    >
      Password reset isn&apos;t available yet. BrightPath accounts aren&apos;t connected in this preview.
    </ComingSoon>
  );
}
