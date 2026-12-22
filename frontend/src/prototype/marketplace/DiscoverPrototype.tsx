"use client";

import { useMemo, useState } from "react";
import { Icon } from "@/components/dashboard/icons";
import { RevealList } from "@/components/motion/Motion";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import {
  AREAS,
  FORMAT_LABEL,
  SAMPLE_COACHES,
  areaLabel,
  coachName,
  formatPeso,
  fromPrice,
  type AreaKey,
  type SampleCoach,
  type SessionFormat,
} from "./fixtures";
import { CoachAvatar, PrototypeNotice, SampleRating } from "./ui";

/**
 * PRESENTATION PROTOTYPE (fictional data). Coach discovery over local fixtures: search, filters and sorting run in
 * memory only. No API, no persistence. Reached only through the gated /discover route.
 */

type PriceBand = "any" | "under-600" | "600-900" | "over-900";
type SortKey = "recommended" | "price-asc" | "price-desc" | "rating" | "reviews";

const PRICE_BANDS: { key: PriceBand; label: string; test: (p: number) => boolean }[] = [
  { key: "any", label: "Any price", test: () => true },
  { key: "under-600", label: "Under ₱600", test: (p) => p < 600 },
  { key: "600-900", label: "₱600 to ₱900", test: (p) => p >= 600 && p <= 900 },
  { key: "over-900", label: "Over ₱900", test: (p) => p > 900 },
];

const SORTS: { key: SortKey; label: string; compare: (a: SampleCoach, b: SampleCoach) => number }[] = [
  { key: "recommended", label: "Recommended", compare: () => 0 },
  { key: "price-asc", label: "Price: low to high", compare: (a, b) => fromPrice(a) - fromPrice(b) },
  { key: "price-desc", label: "Price: high to low", compare: (a, b) => fromPrice(b) - fromPrice(a) },
  { key: "rating", label: "Highest rated (sample)", compare: (a, b) => b.rating - a.rating || b.reviewCount - a.reviewCount },
  { key: "reviews", label: "Most reviewed (sample)", compare: (a, b) => b.reviewCount - a.reviewCount },
];

const FORMATS: SessionFormat[] = ["online", "in-person"];

function matches(coach: SampleCoach, query: string) {
  if (!query) return true;
  const haystack = [
    coachName(coach),
    coach.headline,
    areaLabel(coach.area),
    ...coach.skills,
    ...coach.languages,
    ...coach.services.map((s) => s.title),
  ]
    .join(" ")
    .toLocaleLowerCase();
  return query
    .toLocaleLowerCase()
    .split(/\s+/)
    .filter(Boolean)
    .every((word) => haystack.includes(word));
}

export function DiscoverPrototype() {
  const [query, setQuery] = useState("");
  const [area, setArea] = useState<AreaKey | "all">("all");
  const [formats, setFormats] = useState<SessionFormat[]>([]);
  const [price, setPrice] = useState<PriceBand>("any");
  const [sort, setSort] = useState<SortKey>("recommended");

  const results = useMemo(() => {
    const band = PRICE_BANDS.find((b) => b.key === price)!;
    const order = SORTS.find((s) => s.key === sort)!;
    return SAMPLE_COACHES.filter(
      (c) =>
        matches(c, query.trim()) &&
        (area === "all" || c.area === area) &&
        formats.every((f) => c.formats.includes(f)) &&
        band.test(fromPrice(c)),
    ).sort(order.compare);
  }, [query, area, formats, price, sort]);

  const filtered = query.trim() !== "" || area !== "all" || formats.length > 0 || price !== "any";
  const clear = () => {
    setQuery("");
    setArea("all");
    setFormats([]);
    setPrice("any");
  };
  const toggleFormat = (f: SessionFormat) =>
    setFormats((current) => (current.includes(f) ? current.filter((x) => x !== f) : [...current, f]));

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <PrototypeNotice />

      <div className="rise mt-6" style={{ "--d": "0ms" } as React.CSSProperties}>
        <h1 className="font-serif text-[34px] font-medium leading-[1.08] tracking-[-0.025em] text-navy sm:text-[40px]">
          Discover Coaches
        </h1>
        <p className="mt-2 max-w-[620px] text-pretty text-[16px] leading-[1.55] text-ink">
          Find a Coach for what you want to learn next, from exam review to your first guitar chords. Compare their
          approach, sessions and sample rates, then send a request.
        </p>
      </div>

      <section aria-label="Search and filters" className="rise mt-7" style={{ "--d": "80ms" } as React.CSSProperties}>
        <div role="search" className="relative">
          <label htmlFor="coach-search" className="sr-only">
            Search sample Coaches by name, skill or topic
          </label>
          <Icon name="search" size={18} className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-navy/50" />
          <input
            id="coach-search"
            type="search"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Search by Coach name, skill or topic"
            autoComplete="off"
            className="field h-12 pl-10 pr-4"
          />
        </div>

        <fieldset className="mt-4 min-w-0">
          <legend className="sr-only">Learning area</legend>
          <ul className="flex flex-wrap gap-2">
            {[{ key: "all" as const, label: "All areas" }, ...AREAS].map(({ key, label }) => (
              <li key={key}>
                <Chip pressed={area === key} onClick={() => setArea(key === area && key !== "all" ? "all" : key)}>
                  {label}
                </Chip>
              </li>
            ))}
          </ul>
        </fieldset>

        <div className="mt-4 flex flex-col gap-3 border-t border-navy/10 pt-4 lg:flex-row lg:items-end lg:justify-between">
          <fieldset className="min-w-0">
            <legend className="mb-1.5 text-[13px] font-semibold text-navy">Session format</legend>
            <div className="flex flex-wrap gap-2">
              {FORMATS.map((f) => (
                <Chip key={f} pressed={formats.includes(f)} onClick={() => toggleFormat(f)}>
                  {FORMAT_LABEL[f]}
                </Chip>
              ))}
            </div>
          </fieldset>
          <div className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 lg:w-[460px]">
            <Select id="price-filter" label="Sample session rate" value={price} onChange={(v) => setPrice(v as PriceBand)}>
              {PRICE_BANDS.map((b) => (
                <option key={b.key} value={b.key}>
                  {b.label}
                </option>
              ))}
            </Select>
            <Select id="sort-order" label="Sort by" value={sort} onChange={(v) => setSort(v as SortKey)}>
              {SORTS.map((s) => (
                <option key={s.key} value={s.key}>
                  {s.label}
                </option>
              ))}
            </Select>
          </div>
        </div>
      </section>

      <div className="mt-6 flex min-h-9 flex-wrap items-center justify-between gap-2">
        <p role="status" className="text-[14px] text-ink">
          <strong className="font-semibold text-navy">{results.length}</strong> of {SAMPLE_COACHES.length} sample
          Coaches
        </p>
        {filtered && (
          <button type="button" onClick={clear} className="btn btn-ghost btn-sm">
            <Icon name="close" size={16} />
            Clear filters
          </button>
        )}
      </div>

      {results.length > 0 ? (
        <RevealList playIfVisible delay={0.12} className="mt-3 grid items-start gap-4 md:grid-cols-2 2xl:grid-cols-3">
          {results.map((coach) => (
            <li key={coach.slug}>
              <CoachCard coach={coach} />
            </li>
          ))}
        </RevealList>
      ) : (
        <section
          aria-labelledby="no-results-heading"
          className="mt-3 flex flex-col items-center rounded-2xl border border-dashed border-navy/20 bg-white/60 px-6 py-14 text-center"
        >
          <h2 id="no-results-heading" className="font-serif text-[24px] font-medium tracking-[-0.02em] text-navy">
            No sample Coaches match these filters.
          </h2>
          <p className="mt-2 max-w-[460px] text-pretty text-[15px] leading-[1.6] text-ink">
            Try a broader search, another learning area or a different session format.
          </p>
          <button type="button" onClick={clear} className="btn btn-secondary mt-6">
            Clear filters
          </button>
        </section>
      )}
    </div>
  );
}

function Chip({ pressed, onClick, children }: { pressed: boolean; onClick: () => void; children: React.ReactNode }) {
  return (
    <button
      type="button"
      aria-pressed={pressed}
      onClick={onClick}
      className={`inline-flex h-9 items-center rounded-full border px-3.5 text-[14px] font-medium transition-colors duration-150 motion-reduce:transition-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-navy ${
        pressed ? "border-navy bg-navy text-white" : "border-navy/20 bg-white text-navy hover:border-navy/45"
      }`}
    >
      {pressed && <Icon name="check" size={15} className="-ml-0.5 mr-1.5" />}
      {children}
    </button>
  );
}

function Select({
  id,
  label,
  value,
  onChange,
  children,
}: {
  id: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  children: React.ReactNode;
}) {
  return (
    <div className="min-w-0">
      <label htmlFor={id} className="mb-1.5 block text-[13px] font-semibold text-navy">
        {label}
      </label>
      <select id={id} value={value} onChange={(e) => onChange(e.target.value)} className="field h-11 px-3">
        {children}
      </select>
    </div>
  );
}

function CoachCard({ coach }: { coach: SampleCoach }) {
  const href = `/discover/coaches/${coach.slug}`;
  return (
    <article className="surface group relative flex flex-col p-5 transition-[translate,box-shadow] duration-[120ms] ease-[cubic-bezier(0.2,0.8,0.2,1)] has-[a:focus-visible]:ring-2 has-[a:focus-visible]:ring-navy hover:-translate-y-0.5 hover:shadow-[0_10px_24px_-12px_rgb(27_37_80/0.25)] hover:duration-150 motion-reduce:transition-[box-shadow] motion-reduce:hover:translate-y-0 sm:p-6">
      <div className="flex items-start gap-4">
        <CoachAvatar coach={coach} />
        <div className="min-w-0">
          <h2 className="text-[17px] font-semibold leading-snug text-navy">
            <GuardedLink href={href} className="rounded-sm outline-none after:absolute after:inset-0 after:rounded-[16px]">
              {coachName(coach)}
            </GuardedLink>
          </h2>
          <p className="mt-0.5 text-[14px] leading-snug text-ink">{coach.headline}</p>
        </div>
      </div>

      <p className="mt-4 line-clamp-2 text-[14.5px] leading-[1.55] text-navy/85">{coach.intro}</p>

      <ul aria-label="Skills" className="mt-4 flex flex-wrap gap-1.5">
        <li className="tag font-semibold">{areaLabel(coach.area)}</li>
        {coach.skills.slice(0, 3).map((s) => (
          <li key={s} className="tag tag-muted">
            {s}
          </li>
        ))}
      </ul>

      <dl className="mt-4 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-[13.5px]">
        <dt className="text-ink">Speaks</dt>
        <dd className="text-navy">{coach.languages.join(", ")}</dd>
        <dt className="text-ink">Sessions</dt>
        <dd className="text-navy">
          {coach.formats.map((f) => FORMAT_LABEL[f]).join(" or ")}
          {coach.city && coach.formats.includes("in-person") ? ` · ${coach.city}` : ""}
        </dd>
      </dl>

      <div className="mt-5 flex flex-wrap items-end justify-between gap-3 border-t border-navy/10 pt-4">
        <div>
          <SampleRating coach={coach} />
          <p className="mt-1 text-[14px] text-ink">
            From <span className="text-[16px] font-semibold text-navy">{formatPeso(fromPrice(coach))}</span> per session
            <span className="sr-only"> (sample rate)</span>
          </p>
        </div>
        <span aria-hidden="true" className="inline-flex items-center gap-1.5 text-[14px] font-semibold text-navy">
          View profile
          <Icon
            name="arrowRight"
            size={16}
            className="transition-transform duration-150 group-hover:translate-x-[3px] motion-reduce:transition-none motion-reduce:group-hover:translate-x-0"
          />
        </span>
      </div>
    </article>
  );
}
