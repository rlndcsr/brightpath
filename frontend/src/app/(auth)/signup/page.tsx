import type { Metadata } from "next";
import Link from "next/link";
import { SignUpForm } from "@/components/auth/SignUpForm";

export const metadata: Metadata = { title: "Sign Up" };

export default function SignUpPage() {
  return (
    <>
      <div className="text-center">
        <h1 id="auth-title" className="font-serif text-[40px] font-medium leading-[1.04] tracking-[-0.025em] text-navy sm:text-[44px]">
          Create your <em className="font-semibold">account</em>
        </h1>
        <p className="mx-auto mt-3 max-w-[380px] text-pretty text-[16px] leading-[1.55] text-ink">
          One BrightPath account lets you find a Coach today, and become a Coach later if you choose.
        </p>
      </div>
      <div className="mt-6">
        <SignUpForm labelledBy="auth-title" />
      </div>
      <p className="mt-6 text-center text-[15px] text-ink">
        Already have an account?{" "}
        <Link href="/login" className="font-semibold text-navy underline decoration-navy/35 underline-offset-[3px] transition-colors hover:decoration-navy">
          Sign In
        </Link>
      </p>
    </>
  );
}
