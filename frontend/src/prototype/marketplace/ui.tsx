import { Icon } from "@/components/dashboard/icons";
import { FORMAT_LABEL, formatMinutes, formatPeso, type SampleCoach, type SampleService } from "./fixtures";

/**
 * Persistent prototype notice, shown at the top of every marketplace prototype page. The isolation itself is the route
 * gate (development server plus explicit opt-in); this notice only tells the audience what they are looking at.
 */
export function PrototypeNotice({ children }: { children?: React.ReactNode }) {
  return (
    <p className="flex items-start gap-2.5 rounded-xl border border-sun/70 bg-sun-soft/45 px-4 py-2.5 text-[13.5px] leading-snug text-navy">
      <Icon name="info" size={18} className="mt-px shrink-0 text-warning" />
      <span>
        <strong className="font-semibold">Presentation prototype.</strong>{" "}
        {children ?? "Every Coach, price, rating and review here is fictional sample data. Nothing is booked, paid, sent or saved."}
      </span>
    </p>
  );
}

/** The notice for the Coach service screens. */
export function ServicesPrototypeNotice() {
  return (
    <PrototypeNotice>
      These services are fictional sample data and every action is simulated: nothing is published, shown to Learners or
      saved. Changes last only until you refresh the page or leave My Services.
    </PrototypeNotice>
  );
}

/** Monogram avatar: no photographs of people, real or generated. Decorative next to the visible name. */
export function CoachAvatar({ coach, size = 56 }: { coach: SampleCoach; size?: number }) {
  return (
    <span
      aria-hidden="true"
      style={{ width: size, height: size, fontSize: Math.round(size * 0.36) }}
      className="inline-flex shrink-0 items-center justify-center rounded-full bg-navy font-serif font-medium tracking-[-0.02em] text-white"
    >
      {coach.firstName[0]}
      {coach.lastName[0]}
    </span>
  );
}

/** Illustrative rating: always labelled as sample data, in text, not by the star alone. */
export function SampleRating({ coach, className = "" }: { coach: SampleCoach; className?: string }) {
  return (
    <span className={`inline-flex items-center gap-1.5 text-[14px] text-ink ${className}`}>
      <Star />
      <span className="font-semibold text-navy">{coach.rating.toFixed(1)}</span>
      <span>
        ({coach.reviewCount} sample reviews)
      </span>
    </span>
  );
}

export function Star({ className = "text-[#c98a00]" }: { className?: string }) {
  return (
    <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" className={`shrink-0 ${className}`} fill="currentColor">
      <path d="M12 3.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L12 16.9l-5.2 2.7 1-5.8-4.3-4.1 5.9-.8L12 3.5Z" />
    </svg>
  );
}

/**
 * One learning service as Learners see it in a Coach profile: title, summary, duration, format and sample price, with
 * the row's action (Request on a profile; none in a Coach's preview). Rendered as an `li`.
 */
export function ServiceRow({ service: s, children }: { service: SampleService; children?: React.ReactNode }) {
  return (
    <li className="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0">
        <h3 className="text-[16px] font-semibold text-navy wrap-anywhere">{s.title}</h3>
        <p className="mt-0.5 line-clamp-2 text-[14px] leading-snug text-ink wrap-anywhere">{s.summary}</p>
        <p className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[13.5px] text-ink">
          <span className="inline-flex items-center gap-1">
            <Icon name="clock" size={15} />
            {formatMinutes(s.minutes)}
          </span>
          <span>{s.formats.map((f) => FORMAT_LABEL[f]).join(" or ")}</span>
        </p>
      </div>
      <div className="flex shrink-0 items-center justify-between gap-4 sm:flex-col sm:items-end sm:gap-2">
        <p className="text-[17px] font-semibold text-navy">
          {formatPeso(s.price)}
          <span className="sr-only"> sample rate</span>
        </p>
        {children}
      </div>
    </li>
  );
}

/** Keyboard focus for a label that wraps a visually hidden radio. */
export const choiceFocus = "has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-navy";

/** A single-choice pill: a native radio (visually hidden) inside its label. */
export function ChoicePill({ name, checked, onChange, children }: { name: string; checked: boolean; onChange: () => void; children: React.ReactNode }) {
  return (
    <label
      className={`inline-flex h-10 cursor-pointer items-center rounded-full border px-4 text-[14px] font-medium transition-colors duration-150 motion-reduce:transition-none ${choiceFocus} ${
        checked ? "border-navy bg-navy text-white" : "border-navy/20 bg-white text-navy hover:border-navy/45"
      }`}
    >
      <input type="radio" name={name} checked={checked} onChange={onChange} className="sr-only" />
      {checked && <Icon name="check" size={15} className="-ml-1 mr-1.5" />}
      {children}
    </label>
  );
}
