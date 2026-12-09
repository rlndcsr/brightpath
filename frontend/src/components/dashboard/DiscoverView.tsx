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
      <h1 className="font-serif text-[36px] font-medium leading-[1.06] tracking-[-0.025em] text-navy sm:text-[44px]">
        Discover Coaches
      </h1>
      <p className="mt-2 text-[16px] leading-[1.55] text-ink">Find the right Coach for your learning goals.</p>

      <div role="search" aria-label="Coach search (coming soon)" className="mt-7 flex flex-col gap-3 sm:flex-row">
        <div className="relative min-w-0 flex-1">
          <label htmlFor="coach-search" className="sr-only">
            Search Coaches (coming soon)
          </label>
          <Icon name="search" size={18} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-navy/40" />
          <input
            id="coach-search"
            type="search"
            disabled
            placeholder="Search by subject or skill"
            className="h-12 w-full cursor-not-allowed rounded-full border border-navy/10 bg-white pl-11 pr-28 text-[15px] text-navy placeholder:text-ink/75"
          />
          <span className="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 rounded-full bg-canvas px-2.5 py-1 text-[12px] font-semibold text-ink ring-1 ring-navy/10">
            Coming soon
          </span>
        </div>
        <button
          type="button"
          disabled
          className="inline-flex h-12 shrink-0 cursor-not-allowed items-center justify-center gap-2 rounded-full! border border-navy/10 bg-white px-5 text-[15px] font-semibold text-navy/55"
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
                className="inline-flex h-9 cursor-not-allowed items-center rounded-full! bg-white px-3.5 text-[14px] font-medium text-navy/55 ring-1 ring-navy/10"
              >
                {c}
              </button>
            </li>
          ))}
        </ul>
      </fieldset>

      <section
        aria-labelledby="discover-empty-heading"
        className="mt-8 flex flex-col items-center rounded-[28px] bg-white px-6 py-14 text-center ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)] sm:py-20"
      >
        <span aria-hidden="true" className="inline-flex size-16 items-center justify-center rounded-2xl bg-sky-pale text-navy">
          <Icon name="discover" size={30} />
        </span>
        <h2 id="discover-empty-heading" className="mt-5 text-balance font-serif text-[26px] font-medium tracking-[-0.015em] text-navy">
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
