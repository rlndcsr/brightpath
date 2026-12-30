/**
 * PRESENTATION PROTOTYPE: FICTIONAL DATA ONLY (booking management preview, not the production implementation).
 *
 * Every booking, Learner, reference, date, price, status and transition below is an illustrative presentation choice,
 * not an approved booking policy or lifecycle rule. The Learner and Coach lists are independent scenarios: they are not
 * synchronized and describe no real person or account. Reachable only through the gated routes `/bookings` and
 * `/coach/bookings` (development server plus BRIGHTPATH_MARKETPLACE_PROTOTYPE=1); production builds never import it.
 */

import { SAMPLE_COACHES, type AreaKey, type SessionFormat } from "./fixtures";

export type BookingStatus = "pending" | "awaiting_payment" | "confirmed" | "completed" | "declined" | "cancelled";

export const BOOKING_STATUSES: { key: BookingStatus; label: string }[] = [
  { key: "pending", label: "Pending approval" },
  { key: "awaiting_payment", label: "Awaiting payment" },
  { key: "confirmed", label: "Confirmed" },
  { key: "completed", label: "Completed" },
  { key: "declined", label: "Declined" },
  { key: "cancelled", label: "Cancelled" },
];
export const statusLabel = (s: BookingStatus) => BOOKING_STATUSES.find((x) => x.key === s)?.label ?? s;

export type Person = { firstName: string; lastName: string };

export type Booking = {
  id: string;
  /** Sample reference, shown as such. */
  reference: string;
  /** The other party: the Coach on the Learner's list, the Learner on the Coach's. */
  person: Person;
  /** Learner side only: links to the fictional public profile. */
  coachSlug?: string;
  service: { title: string; area: AreaKey; minutes: number; price: number };
  /** Days from today, so the walkthrough always has upcoming and past sessions. */
  dayOffset: number;
  time: string;
  format: SessionFormat;
  location?: string;
  goals: string;
  status: BookingStatus;
};

function withCoach(slug: string, serviceIndex: number, b: Omit<Booking, "person" | "coachSlug" | "service" | "format"> & { format?: SessionFormat }): Booking {
  const coach = SAMPLE_COACHES.find((c) => c.slug === slug);
  if (!coach) throw new Error(`Unknown sample Coach ${slug}`);
  const s = coach.services[serviceIndex];
  const format = b.format ?? coach.formats[0];
  return {
    ...b,
    person: { firstName: coach.firstName, lastName: coach.lastName },
    coachSlug: coach.slug,
    service: { title: s.title, area: coach.area, minutes: s.minutes, price: s.price },
    format,
    location: format === "in-person" ? coach.city : undefined,
  };
}

/** Maya's side (the fictional Learner): one booking per status. */
export const LEARNER_BOOKINGS: Booking[] = [
  withCoach("andrea-villanueva", 1, {
    id: "lb-1", reference: "BP-SAMPLE-1042", dayOffset: 3, time: "4:00 PM", status: "pending",
    goals: "I'm taking the UPCAT next year and want a timed practice set for math and reading comprehension.",
  }),
  withCoach("mika-dela-cruz", 1, {
    id: "lb-2", reference: "BP-SAMPLE-1038", dayOffset: 5, time: "7:30 PM", status: "awaiting_payment",
    goals: "Target band 7 for speaking. Part 2 cue cards are where I lose the most time.",
  }),
  withCoach("paolo-reyes", 0, {
    id: "lb-3", reference: "BP-SAMPLE-1031", dayOffset: 2, time: "10:30 AM", status: "confirmed",
    goals: "Build a small JavaScript to-do app and understand how the DOM updates.",
  }),
  withCoach("katrina-bautista", 0, {
    id: "lb-4", reference: "BP-SAMPLE-1017", dayOffset: -6, time: "3:30 PM", status: "completed",
    goals: "Review stoichiometry before my chemistry long test.",
  }),
  withCoach("hiroshi-tan", 0, {
    id: "lb-5", reference: "BP-SAMPLE-1035", dayOffset: 4, time: "6:00 PM", status: "declined",
    goals: "Survival Japanese for a trip to Osaka in March.",
  }),
  withCoach("lara-gonzales", 0, {
    id: "lb-6", reference: "BP-SAMPLE-1022", dayOffset: 1, time: "1:00 PM", status: "cancelled",
    goals: "Learn XLOOKUP and PivotTables for my weekly sales report.",
  }),
];

/** Fictional services for the Coach's side. Real services (Feature 004) are never read here. */
const ielts: Booking["service"] = { title: "IELTS Speaking Mock Interview", area: "languages", minutes: 60, price: 750 };
const excel: Booking["service"] = { title: "Excel for Everyday Reporting", area: "technology", minutes: 90, price: 900 };

/** The Coach's side: requests for the sample services from fictional Learners. */
export const COACH_BOOKINGS: Booking[] = [
  { id: "cb-1", reference: "BP-SAMPLE-2051", person: { firstName: "Bianca", lastName: "Ramos" }, service: ielts, dayOffset: 2, time: "6:00 PM", format: "online", status: "pending",
    goals: "I have my IELTS exam in three weeks and freeze on Part 3 follow-up questions. I'd like a full mock and honest feedback." },
  { id: "cb-2", reference: "BP-SAMPLE-2049", person: { firstName: "Joshua", lastName: "Lim" }, service: excel, dayOffset: 4, time: "9:00 AM", format: "in-person", location: "Makati City", status: "pending",
    goals: "Our team sends a weekly sales report by hand. I want to rebuild it with tables and a PivotTable so it refreshes." },
  { id: "cb-3", reference: "BP-SAMPLE-2047", person: { firstName: "Patricia", lastName: "Gomez" }, service: ielts, dayOffset: 6, time: "7:30 PM", format: "online", status: "pending",
    goals: "Aiming for band 7.5 for a nursing application. Pronunciation is my weakest area." },
  { id: "cb-4", reference: "BP-SAMPLE-2044", person: { firstName: "Rafael", lastName: "Cruz" }, service: excel, dayOffset: 3, time: "1:00 PM", format: "online", status: "awaiting_payment",
    goals: "Learn lookups and charts for monthly inventory tracking." },
  { id: "cb-5", reference: "BP-SAMPLE-2040", person: { firstName: "Nina", lastName: "Aquino" }, service: ielts, dayOffset: 1, time: "8:00 PM", format: "online", status: "confirmed",
    goals: "Second mock interview to check progress since our last session." },
  { id: "cb-6", reference: "BP-SAMPLE-2036", person: { firstName: "Daniel", lastName: "Uy" }, service: excel, dayOffset: 5, time: "10:30 AM", format: "in-person", location: "Makati City", status: "confirmed",
    goals: "Clean up a messy client list and summarise it by region." },
  { id: "cb-7", reference: "BP-SAMPLE-2028", person: { firstName: "Sofia", lastName: "Mercado" }, service: ielts, dayOffset: -4, time: "5:00 PM", format: "online", status: "completed",
    goals: "Practise Part 2 answers with a clear structure." },
];

export const personName = (p: Person) => `${p.firstName} ${p.lastName}`;

const dayFormat = new Intl.DateTimeFormat("en-PH", { weekday: "short", day: "numeric", month: "short", year: "numeric" });
export function sessionDate(today: Date, offset: number) {
  return dayFormat.format(new Date(today.getFullYear(), today.getMonth(), today.getDate() + offset));
}

/** Counts per status, derived from the list shown. */
export function countByStatus(list: Booking[]) {
  const counts = Object.fromEntries(BOOKING_STATUSES.map((s) => [s.key, 0])) as Record<BookingStatus, number>;
  for (const b of list) counts[b.status] += 1;
  return counts;
}
