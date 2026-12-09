import Link from "next/link";
import { Arrow } from "./SiteHeader";
import { PageHeader } from "./Sky";

export function ComingSoon({
  title,
  children,
  actions,
}: {
  title: React.ReactNode;
  children: React.ReactNode;
  /** Replaces the default "Back to Home" / "Find a Coach" pair when provided. */
  actions?: React.ReactNode;
}) {
  return (
    <>
      <PageHeader eyebrow="Coming soon" title={title}>
        {children}
      </PageHeader>
      <div className="mx-auto flex w-full max-w-[1152px] justify-center px-6 py-16">
        <div className="pill-pair">
          {actions ?? (
            <>
              <Link href="/" className="btn btn-primary pr-9">Back to Home</Link>
              <Link href="/coaches" className="btn btn-secondary ring-1 ring-navy/10">Find a Coach <Arrow /></Link>
            </>
          )}
        </div>
      </div>
    </>
  );
}
