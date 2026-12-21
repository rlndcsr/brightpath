// Onboarding form model, spec limits and client feedback (FR-015 to FR-021, FR-028, FR-029; research R11).
// Client checks give immediate feedback only and use the backend's messages verbatim (contracts §9). The backend
// validates every save authoritatively, and its 422 messages are shown as they come.

import type { CoachFieldKey, CoachProfileFields } from "@/lib/api";
import { LANGUAGES, LEARNING_AREAS } from "@/lib/coach/catalog";
import { checkLink, countCodePoints, normalizeText, skillKey } from "@/lib/coach/text";

/** Spec limits (FR-015, FR-016, FR-018, FR-020), counted in code points after NFC and trimming. */
export const LIMITS = {
  headlineMin: 5,
  headline: 80,
  introductionMin: 40,
  introduction: 600,
  skillMin: 2,
  skill: 50,
  skills: 12,
  experience: 1000,
  education: 500,
  certifications: 500,
  links: 3,
  link: 2048,
} as const;

/** Input-length ceiling for a limit: room for astral characters (2 UTF-16 units) and surrounding whitespace. */
export const inputCeiling = (limit: number) => limit * 2 + 20;

/** The values being edited. Languages and learning areas hold catalog codes; links keep empty inputs. */
export type DraftForm = {
  headline: string;
  introduction: string;
  languages: string[];
  learningAreas: string[];
  skills: string[];
  experience: string;
  education: string;
  certifications: string;
  links: string[];
};

export const EMPTY_FORM: DraftForm = {
  headline: "",
  introduction: "",
  languages: [],
  learningAreas: [],
  skills: [],
  experience: "",
  education: "",
  certifications: "",
  links: [""],
};

export type ErrorKey = Exclude<keyof DraftForm, "links"> | "links" | "photo" | `link${number}`;
export type FieldErrors = Partial<Record<ErrorKey, string>>;

/** API field keys saved by each step's Continue (data-model §4). Step 4 (Review) has no fields. */
export const STEP_FIELDS: Record<number, CoachFieldKey[]> = {
  1: ["headline", "introduction", "languages"],
  2: ["learning_areas", "skills"],
  3: ["experience", "education", "certifications", "portfolio_links"],
  4: [],
};

const ALL_FIELDS: CoachFieldKey[] = [...STEP_FIELDS[1], ...STEP_FIELDS[2], ...STEP_FIELDS[3]];

export function fromFields(f: CoachProfileFields): DraftForm {
  return {
    headline: f.headline ?? "",
    introduction: f.introduction ?? "",
    languages: [...(f.languages ?? [])],
    learningAreas: [...(f.learning_areas ?? [])],
    skills: [...(f.skills ?? [])],
    experience: f.experience ?? "",
    education: f.education ?? "",
    certifications: f.certifications ?? "",
    links: f.portfolio_links?.length ? [...f.portfolio_links] : [""],
  };
}

const text = (value: string) => (value.trim() ? value : null);

/**
 * The request `fields` for the given keys (all keys when omitted). Text is sent as typed, so the backend applies
 * its own normalization; whitespace-only text is sent as null (cleared), and empty link inputs are left out.
 */
export function toFields(form: DraftForm, keys: CoachFieldKey[] = ALL_FIELDS): Partial<CoachProfileFields> {
  const all: CoachProfileFields = {
    headline: text(form.headline),
    introduction: text(form.introduction),
    languages: form.languages,
    learning_areas: form.learningAreas,
    skills: form.skills,
    experience: text(form.experience),
    education: text(form.education),
    certifications: text(form.certifications),
    portfolio_links: form.links.map((l) => l.trim()).filter(Boolean),
  };
  const out: Partial<CoachProfileFields> = {};
  for (const key of keys) (out as Record<string, unknown>)[key] = all[key];
  return out;
}

/** UI indexes of the non-empty link inputs: the backend's `portfolio_links.N` refers to the N-th of these. */
export const sentLinkIndexes = (form: DraftForm) => form.links.flatMap((l, i) => (l.trim() ? [i] : []));

/** Whether two forms would save the same information (normalized, as the backend stores it). */
export function sameForm(a: DraftForm, b: DraftForm): boolean {
  const comparable = (f: DraftForm) =>
    JSON.stringify([
      normalizeText(f.headline),
      normalizeText(f.introduction, true),
      f.languages,
      f.learningAreas,
      f.skills,
      normalizeText(f.experience, true),
      normalizeText(f.education, true),
      normalizeText(f.certifications, true),
      f.links.map((l) => l.trim()).filter(Boolean),
    ]);
  return comparable(a) === comparable(b);
}

/** The step (1 to 3) that holds a field error. */
export function stepOf(key: ErrorKey): number {
  if (key === "photo" || key === "headline" || key === "introduction" || key === "languages") return 1;
  if (key === "learningAreas" || key === "skills") return 2;
  return 3;
}

/** The element that receives focus for an error. */
export function errorTarget(key: ErrorKey): string {
  const ids: Record<string, string> = {
    photo: "co-photo",
    headline: "co-headline",
    introduction: "co-introduction",
    languages: "co-languages",
    learningAreas: "co-learning-areas",
    skills: "co-skills",
    experience: "co-experience",
    education: "co-education",
    certifications: "co-certifications",
    links: "co-links",
  };
  const link = /^link(\d+)$/.exec(key);
  return link ? `co-link-${link[1]}` : ids[key];
}

// Verbatim backend messages (contracts §9).
export const MESSAGES = {
  headlineMissing: "Enter a professional headline.",
  headlineLength: "Use 5 to 80 characters for your headline.",
  headlineMax: "Keep your headline to 80 characters or fewer.",
  introductionMissing: "Write a professional introduction.",
  introductionLength: "Use 40 to 600 characters for your introduction.",
  introductionMax: "Keep your introduction to 600 characters or fewer.",
  languagesMissing: "Choose at least one language.",
  languagesCatalog: "Choose languages from the list.",
  learningAreasMissing: "Choose at least one learning area.",
  learningAreasCatalog: "Choose learning areas from the list.",
  skillsMissing: "Add at least one skill.",
  skillsMax: "Add up to 12 skills.",
  skillLength: "Use 2 to 50 characters for each skill.",
  skillDuplicate: "Each skill can be added once.",
  experienceMax: "Keep your experience to 1,000 characters or fewer.",
  educationMax: "Keep your education to 500 characters or fewer.",
  certificationsMax: "Keep your certifications to 500 characters or fewer.",
  linksMax: "Add up to 3 links.",
  linkInvalid: "Enter a full link starting with http:// or https://.",
  linkLength: "Keep each link to 2,048 characters or fewer.",
  linkCredentials: "Remove the username or password from this link.",
  linkDuplicate: "Each link can be added once.",
  photoType: "Choose a JPEG, PNG or WebP image.",
  photoSize: "Choose an image of 2 MB or less.",
  photoMissing: "Choose an image to upload.",
  reload: "Reload the page and try again.",
} as const;

/** Checks a new skill before it is added (FR-018). Returns an error message, or null when it can be added. */
export function skillError(skill: string, skills: string[]): string | null {
  const length = countCodePoints(skill);
  if (length < LIMITS.skillMin || length > LIMITS.skill) return MESSAGES.skillLength;
  if (skills.some((s) => skillKey(s) === skillKey(skill))) return MESSAGES.skillDuplicate;
  if (skills.length >= LIMITS.skills) return MESSAGES.skillsMax;
  return null;
}

/**
 * Client feedback for a step (1 to 3). `strict` applies the Continue rules (required items and minimums, FR-029);
 * otherwise only the draft rules (maximums, formats and counts, FR-028).
 */
export function validateStep(step: number, f: DraftForm, strict: boolean): FieldErrors {
  const e: FieldErrors = {};
  if (step === 1) {
    const headline = countCodePoints(f.headline);
    if (strict && headline === 0) e.headline = MESSAGES.headlineMissing;
    else if (strict && (headline < LIMITS.headlineMin || headline > LIMITS.headline)) e.headline = MESSAGES.headlineLength;
    else if (headline > LIMITS.headline) e.headline = MESSAGES.headlineMax;

    const intro = countCodePoints(f.introduction, true);
    if (strict && intro === 0) e.introduction = MESSAGES.introductionMissing;
    else if (strict && (intro < LIMITS.introductionMin || intro > LIMITS.introduction)) e.introduction = MESSAGES.introductionLength;
    else if (intro > LIMITS.introduction) e.introduction = MESSAGES.introductionMax;

    if (f.languages.some((c) => !LANGUAGES.some((l) => l.code === c))) e.languages = MESSAGES.languagesCatalog;
    else if (strict && f.languages.length === 0) e.languages = MESSAGES.languagesMissing;
  }
  if (step === 2) {
    if (f.learningAreas.some((c) => !LEARNING_AREAS.some((a) => a.code === c))) e.learningAreas = MESSAGES.learningAreasCatalog;
    else if (strict && f.learningAreas.length === 0) e.learningAreas = MESSAGES.learningAreasMissing;

    if (f.skills.length > LIMITS.skills) e.skills = MESSAGES.skillsMax;
    else if (strict && f.skills.length === 0) e.skills = MESSAGES.skillsMissing;
    else if (f.skills.some((s) => countCodePoints(s) < LIMITS.skillMin || countCodePoints(s) > LIMITS.skill)) e.skills = MESSAGES.skillLength;
  }
  if (step === 3) {
    if (countCodePoints(f.experience, true) > LIMITS.experience) e.experience = MESSAGES.experienceMax;
    if (countCodePoints(f.education, true) > LIMITS.education) e.education = MESSAGES.educationMax;
    if (countCodePoints(f.certifications, true) > LIMITS.certifications) e.certifications = MESSAGES.certificationsMax;

    const filled = sentLinkIndexes(f);
    if (filled.length > LIMITS.links) e.links = MESSAGES.linksMax;
    const seen = new Set<string>();
    for (const i of filled) {
      const value = f.links[i].trim();
      if (Array.from(value).length > LIMITS.link) {
        e[`link${i}`] = MESSAGES.linkLength;
        continue;
      }
      const check = checkLink(value);
      if (!check.ok) e[`link${i}`] = check.reason === "credentials" ? MESSAGES.linkCredentials : MESSAGES.linkInvalid;
      else if (seen.has(check.key)) e[`link${i}`] = MESSAGES.linkDuplicate;
      else seen.add(check.key);
    }
  }
  return e;
}

/** Draft-rule feedback across every step (Save and exit, FR-028). */
export function validateDraft(f: DraftForm): FieldErrors {
  return { ...validateStep(1, f, false), ...validateStep(2, f, false), ...validateStep(3, f, false) };
}

/**
 * Maps a 422 body (`fields.<key>`, `fields.<key>.N`, `photo_id`) to form errors, keeping the backend's first
 * message per field verbatim. `linkIndexes` are the UI indexes of the links that were sent. Messages for keys the
 * form cannot show next to a field (tokens, unknown keys) are returned in `other`.
 */
export function mapServerErrors(errors: Record<string, string[]> | undefined, linkIndexes: number[]): { fields: FieldErrors; other: string[] } {
  const fields: FieldErrors = {};
  const other: string[] = [];
  const keyFor: Record<string, ErrorKey> = {
    headline: "headline",
    introduction: "introduction",
    languages: "languages",
    learning_areas: "learningAreas",
    skills: "skills",
    experience: "experience",
    education: "education",
    certifications: "certifications",
    portfolio_links: "links",
  };
  for (const [name, messages] of Object.entries(errors ?? {})) {
    const message = messages?.[0];
    if (!message) continue;
    let key: ErrorKey | undefined;
    if (name === "photo_id") key = "photo";
    const match = /^fields\.([a-z_]+)(?:\.(\d+))?$/.exec(name);
    if (match) {
      const [, field, index] = match;
      if (field === "portfolio_links" && index !== undefined) {
        const ui = linkIndexes[Number(index)];
        key = ui === undefined ? "links" : `link${ui}`;
      } else key = keyFor[field];
    }
    if (key) {
      if (!fields[key]) fields[key] = message;
    } else if (!other.includes(message)) other.push(message);
  }
  return { fields, other };
}
