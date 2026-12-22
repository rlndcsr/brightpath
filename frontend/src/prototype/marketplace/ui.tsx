import { Icon } from "@/components/dashboard/icons";
import type { SampleCoach } from "./fixtures";

/**
 * Persistent prototype notice, shown at the top of every marketplace prototype page. The isolation itself is the route
 * gate (development server plus explicit opt-in); this notice only tells the audience what they are looking at.
 */
export function PrototypeNotice() {
  return (
    <p className="flex items-start gap-2.5 rounded-xl border border-sun/70 bg-sun-soft/45 px-4 py-2.5 text-[13.5px] leading-snug text-navy">
      <Icon name="info" size={18} className="mt-px shrink-0 text-warning" />
      <span>
        <strong className="font-semibold">Presentation prototype.</strong> Every Coach, price, rating and review here is
        fictional sample data. Nothing is booked, paid, sent or saved.
      </span>
    </p>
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
