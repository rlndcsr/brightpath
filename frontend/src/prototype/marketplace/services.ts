/**
 * PRESENTATION PROTOTYPE: FICTIONAL DATA ONLY (Coach service creation preview, not the production implementation).
 *
 * The sample services, the fields and every validation limit below are illustrative choices for a CEO/PM walkthrough,
 * not approved business rules. Nothing here reads or writes a real service record, and nothing is ever published or
 * shown to Learners. Reachable only through the gated routes in `app/(dashboard)/coach/services` (development server
 * plus BRIGHTPATH_MARKETPLACE_PROTOTYPE=1); production builds never import it.
 */

import { type AreaKey, type SampleService, type SessionFormat } from "./fixtures";

export type LearnerLevel = "beginner" | "intermediate" | "advanced" | "all";
export type FormatChoice = "online" | "in-person" | "both";
export type ServiceStatus = "active" | "draft";

export const LEVELS: { key: LearnerLevel; label: string }[] = [
  { key: "beginner", label: "Beginner" },
  { key: "intermediate", label: "Intermediate" },
  { key: "advanced", label: "Advanced" },
  { key: "all", label: "All levels" },
];
export const FORMAT_CHOICES: { key: FormatChoice; label: string }[] = [
  { key: "online", label: "Online" },
  { key: "in-person", label: "Face-to-face" },
  { key: "both", label: "Both" },
];
export const DURATIONS = [30, 45, 60, 90, 120];

/** Illustrative limits for the prototype only. */
export const LIMITS = { title: 80, description: 800, skills: 8, skill: 40, outcomes: 5, preparation: 300, location: 80, price: 100_000 };

export type ServiceDraft = {
  title: string;
  area: AreaKey | "";
  description: string;
  skills: string[];
  level: LearnerLevel | "";
  /** One outcome per line. */
  outcomes: string;
  preparation: string;
  format: FormatChoice | "";
  location: string;
  minutes: number | null;
  /** As typed, in whole pesos. */
  price: string;
};

export type CoachService = ServiceDraft & { id: string; status: ServiceStatus };

export const EMPTY_DRAFT: ServiceDraft = {
  title: "",
  area: "",
  description: "",
  skills: [],
  level: "",
  outcomes: "",
  preparation: "",
  format: "",
  location: "",
  minutes: null,
  price: "",
};

export const SAMPLE_SERVICES: CoachService[] = [
  {
    id: "svc-ielts-speaking",
    status: "active",
    title: "IELTS Speaking Mock Interview",
    area: "languages",
    description:
      "A full three-part IELTS Speaking test under timed conditions, followed by band-by-band feedback on fluency, vocabulary, grammar and pronunciation, and a short plan for your next week of practice.",
    skills: ["IELTS Speaking", "Fluency", "Pronunciation"],
    level: "intermediate",
    outcomes: "Know your estimated band for each criterion\nAnswer Part 2 cue cards with a clear structure\nLeave with three focused practice drills",
    preparation: "A quiet room, a working microphone and your target band score.",
    format: "online",
    location: "",
    minutes: 60,
    price: "750",
  },
  {
    id: "svc-excel-reporting",
    status: "active",
    title: "Excel for Everyday Reporting",
    area: "technology",
    description:
      "Turn messy spreadsheets into clean weekly reports. We work on your own sample data with tables, lookups, PivotTables and simple charts you can reuse every week.",
    skills: ["Excel", "PivotTables", "XLOOKUP"],
    level: "beginner",
    outcomes: "Clean and structure raw data as a table\nSummarise it with a PivotTable\nBuild a one-page report you can refresh",
    preparation: "A laptop with Microsoft Excel or Excel for the web.",
    format: "both",
    location: "Makati City",
    minutes: 90,
    price: "900",
  },
  {
    id: "svc-watercolour-florals",
    status: "draft",
    title: "Watercolour Basics: Loose Florals",
    area: "creative",
    description:
      "A relaxed introduction to loose watercolour florals: water control, simple brush strokes and building a small bouquet from light to dark layers.",
    skills: ["Watercolour", "Brush control"],
    level: "beginner",
    outcomes: "Control water-to-paint ratios\nPaint three simple flower shapes\nFinish a small bouquet painting",
    preparation: "",
    format: "in-person",
    location: "Quezon City",
    minutes: 120,
    price: "1200",
  },
];

export const levelLabel = (key: LearnerLevel | "") => LEVELS.find((l) => l.key === key)?.label ?? "";
export const formatsOf = (format: FormatChoice | ""): SessionFormat[] =>
  format === "both" ? ["online", "in-person"] : format ? [format] : [];
export const outcomeList = (outcomes: string) =>
  outcomes
    .split("\n")
    .map((o) => o.trim())
    .filter(Boolean);
/** Whole pesos; commas and spaces allowed. NaN when it isn't a whole number. */
export const priceValue = (price: string) => {
  const v = price.replace(/[,\s]/g, "");
  return /^\d+$/.test(v) ? Number(v) : NaN;
};

export type ServiceField = "title" | "area" | "description" | "skills" | "level" | "outcomes" | "format" | "location" | "minutes" | "price";
export const FIELD_ID: Record<ServiceField, string> = {
  title: "service-title",
  area: "service-area",
  description: "service-description",
  skills: "service-skills",
  level: "service-level",
  outcomes: "service-outcomes",
  format: "service-format",
  location: "service-location",
  minutes: "service-duration",
  price: "service-price",
};

/** Prototype validation before preview and creation. Ordered as the form. */
export function validateService(d: ServiceDraft): Partial<Record<ServiceField, string>> {
  const e: Partial<Record<ServiceField, string>> = {};
  const title = d.title.trim();
  if (!title) e.title = "Enter a service title.";
  else if (title.length > LIMITS.title) e.title = `Keep the title to ${LIMITS.title} characters or fewer.`;
  if (!d.area) e.area = "Choose a learning area.";
  const description = d.description.trim();
  if (!description) e.description = "Describe what Learners can expect.";
  else if (description.length < 40) e.description = "Add a little more detail (at least 40 characters).";
  else if (description.length > LIMITS.description) e.description = `Keep the description to ${LIMITS.description} characters or fewer.`;
  if (d.skills.length === 0) e.skills = "Add at least one skill or topic.";
  if (!d.level) e.level = "Choose a Learner level.";
  const outcomes = outcomeList(d.outcomes);
  if (outcomes.length === 0) e.outcomes = "Add at least one learning outcome.";
  else if (outcomes.length > LIMITS.outcomes) e.outcomes = `List up to ${LIMITS.outcomes} outcomes.`;
  if (!d.format) e.format = "Choose a session format.";
  if ((d.format === "in-person" || d.format === "both") && !d.location.trim()) e.location = "Enter a sample location for face-to-face sessions.";
  if (!d.minutes) e.minutes = "Choose a session duration.";
  const price = priceValue(d.price);
  if (!d.price.trim()) e.price = "Enter a sample price per session.";
  else if (Number.isNaN(price) || price <= 0) e.price = "Enter a whole peso amount greater than 0.";
  else if (price > LIMITS.price) e.price = "Enter a sample price of ₱100,000 or less.";
  return e;
}

/** Saving a draft needs only a title. */
export function validateDraft(d: ServiceDraft): Partial<Record<ServiceField, string>> {
  return d.title.trim() ? {} : { title: "Enter a service title to save a draft." };
}

/** The Learner-facing row shape used by Coach profiles; null until the service is complete. */
export function toSampleService(s: CoachService | (ServiceDraft & { id?: string })): SampleService | null {
  if (Object.keys(validateService(s)).length > 0 || !s.minutes) return null;
  return {
    id: s.id ?? "preview",
    title: s.title.trim(),
    summary: s.description.trim(),
    minutes: s.minutes,
    formats: formatsOf(s.format),
    price: priceValue(s.price),
  };
}
