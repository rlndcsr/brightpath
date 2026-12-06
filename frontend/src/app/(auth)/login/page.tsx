import type { Metadata } from "next";
import Link from "next/link";
import { SignInForm } from "@/components/auth/SignInForm";

export const metadata: Metadata = { title: "Sign In" };

export default function SignInPage() {
  return (
    <>
      <div className="text-center">
        <h1 id="auth-title" className="font-serif text-[40px] font-medium leading-[1.04] tracking-[-0.025em] text-navy sm:text-[44px]">
          Welcome <em className="font-semibold">back</em>
        </h1>
        <p className="mx-auto mt-3 max-w-[380px] text-pretty text-[16px] leading-[1.55] text-ink">
          Sign in to pick up where you left off on BrightPath.
        </p>
      </div>
      <div className="mt-6">
        <SignInForm labelledBy="auth-title" />
      </div>
      <p className="mt-6 text-center text-[15px] text-ink">
        New to BrightPath?{" "}
        <Link href="/signup" className="font-semibold text-navy underline decoration-navy/35 underline-offset-[3px] transition-colors hover:decoration-navy">
          Create an account
        </Link>
      </p>
    </>
  );
}
