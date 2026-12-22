import { Icon } from "./icons";

/**
 * Coach discovery foundation (FR-102). The controls show where search and filtering will go, but are disabled and
 * labelled "coming soon"; nothing is searched, filtered or requested. No Coaches, ratings, reviews, prices,
 * availability or counts are shown, because none exist yet.
 */

const CATEGORIES = ["Academics", "Technology", "Languages", "Creative Skills", "Career & Business", "Gaming & Hobbies"];

export function DiscoverView() {
  return (
    <div className="rise w-full pb-16 pt-6 sm:pt-8">
      <h1 className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy sm:text-[40px]">
        Discover Coaches
      </h1>
      <p className="mt-2 text-[16px] leading-[1.55] text-ink">Find the right Coach for your learning goals.</p>

      <div role="search" aria-label="Coach search (coming soon)" className="mt-7 flex flex-col gap-2.5 sm:flex-row">
        <div className="relative min-w-0 flex-1">
          <label htmlFor="coach-search" className="sr-only">
            Search Coaches (coming soon)
          </label>
          <Icon name="search" size={18} className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-navy/40" />
          <input
            id="coach-search"
            type="search"
            disabled
            placeholder="Search by subject or skill"
            className="h-12 w-full cursor-not-allowed rounded-[10px] border border-navy/12 bg-white pl-10 pr-28 text-[15px] text-navy shadow-[0_1px_2px_rgb(27_37_80/0.04)] placeholder:text-ink/75"
          />
          <span className="tag tag-muted pointer-events-none absolute right-2.5 top-1/2 min-h-6 -translate-y-1/2 px-2 text-[12px] font-semibold">
            Coming soon
          </span>
        </div>
        <button
          type="button"
          disabled
          className="btn btn-secondary h-12 shrink-0 gap-2 px-4"
        >
          <Icon name="filter" size={18} />
          Filters
          <span className="sr-only">(coming soon)</span>
        </button>
      </div>

      <fieldset disabled className="mt-4 min-w-0">
        <legend className="sr-only">Categories (coming soon)</legend>
        <ul className="flex flex-wrap gap-2">
          {CATEGORIES.map((c) => (
            <li key={c}>
              <button
                type="button"
                className="inline-flex h-9 cursor-not-allowed items-center rounded-full border border-navy/12 bg-white px-3.5 text-[14px] font-medium text-navy/60"
              >
                {c}
              </button>
            </li>
          ))}
        </ul>
      </fieldset>

      <section
        aria-labelledby="discover-empty-heading"
        className="mt-8 flex flex-col items-center rounded-2xl border border-dashed border-navy/20 bg-white/60 px-6 py-14 text-center sm:py-20"
      >
        <EmptyArt />
        <h2 id="discover-empty-heading" className="mt-6 text-balance font-serif text-[24px] font-medium tracking-[-0.02em] text-navy">
          Coach discovery is coming soon.
        </h2>
        <p className="mt-2 max-w-[520px] text-pretty text-[15px] leading-[1.6] text-ink">
          We&apos;re building a space where you can discover Coaches and explore new learning opportunities. Check back
          as BrightPath&apos;s marketplace becomes available.
        </p>
      </section>
    </div>
  );
}

/** Decorative: the BrightPath path leading to the gold sun, echoing the Home band. Hidden from assistive technology. */
function EmptyArt() {
  return (
    <svg aria-hidden="true" width="132" height="64" viewBox="0 0 132 64" fill="none">
      <path d="M6 54 C 40 52, 62 30, 92 30" stroke="var(--color-navy)" strokeOpacity="0.35" strokeWidth="2.5" strokeLinecap="round" strokeDasharray="1 8" />
      <circle cx="108" cy="28" r="18" fill="var(--color-sun)" />
      <circle cx="108" cy="28" r="26" stroke="var(--color-sun)" strokeOpacity="0.45" strokeWidth="1.5" />
    </svg>
  );
}
