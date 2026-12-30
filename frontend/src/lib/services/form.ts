import type { CoachService, DeliveryFormat, ExperienceLevel, LocationArea, ServiceFieldKey, ServiceInput, ServiceLocation } from "@/lib/api";
import { countCodePoints, normalizeSkill, normalizeText, skillKey } from "@/lib/coach/text";
import { LIMITS, needsLocation } from "./catalog";
import { checkPrice, editablePrice } from "./price";

// The editor's form: conversion to and from the API and immediate feedback. Rules and messages mirror
// backend/app/CoachServices/ServiceRules.php, which decides every save.

export type ServiceForm = {
  title: string;
  learning_area: string;
  description: string;
  skills: string[];
  experience_level: ExperienceLevel | "";
  /** One outcome per line. */
  outcomes: string;
  preparation: string;
  delivery_format: DeliveryFormat | "";
  /** Kept while the format is Online, so switching back loses nothing. It is never sent for an Online service. */
  location: ServiceLocation | null;
  duration_minutes: number | null;
  /** As typed. */
  price: string;
};

export type ServiceErrors = Partial<Record<ServiceFieldKey, string>>;

export const EMPTY_FORM: ServiceForm = {
  title: "",
  learning_area: "",
  description: "",
  skills: [],
  experience_level: "",
  outcomes: "",
  preparation: "",
  delivery_format: "",
  location: null,
  duration_minutes: null,
  price: "",
};

/** Fields in form order, with the element each error links to. */
export const FIELD_ID: Record<ServiceFieldKey, string> = {
  title: "service-title",
  learning_area: "service-area",
  description: "service-description",
  skills: "service-skills",
  experience_level: "service-level",
  outcomes: "service-outcomes",
  preparation: "service-preparation",
  delivery_format: "service-format",
  location: "service-location",
  duration_minutes: "service-duration",
  price: "service-price",
};
export const FIELD_ORDER = Object.keys(FIELD_ID) as ServiceFieldKey[];

export function toForm({ fields: f }: CoachService): ServiceForm {
  return {
    title: f.title ?? "",
    learning_area: f.learning_area ?? "",
    description: f.description ?? "",
    skills: f.skills,
    experience_level: f.experience_level ?? "",
    outcomes: f.outcomes.join("\n"),
    preparation: f.preparation ?? "",
    delivery_format: f.delivery_format ?? "",
    location: f.location,
    duration_minutes: f.duration_minutes,
    price: f.price === null ? "" : editablePrice(f.price),
  };
}

export const outcomeList = (text: string) => text.split(/\r?\n/).map(normalizeSkill).filter(Boolean);

/** The full document. Text that fails a check is sent as typed, so the backend refuses it instead of a value changing silently. */
export function toInput(form: ServiceForm): ServiceInput {
  const price = checkPrice(form.price);
  const place = needsLocation(form.delivery_format) || !form.delivery_format ? form.location : null;
  return {
    title: normalizeText(form.title) || null,
    learning_area: form.learning_area || null,
    description: normalizeText(form.description, true) || null,
    skills: form.skills,
    experience_level: form.experience_level || null,
    outcomes: outcomeList(form.outcomes),
    preparation: normalizeText(form.preparation, true) || null,
    delivery_format: form.delivery_format || null,
    location: place ? { area_id: place.area.id, city_id: place.city?.id ?? null } : null,
    duration_minutes: form.duration_minutes,
    price: price.ok ? price.value : form.price.trim() || null,
  };
}

/** Whether two forms would save the same information. */
export const sameForm = (a: ServiceForm, b: ServiceForm) => JSON.stringify(toInput(a)) === JSON.stringify(toInput(b)) && a.price.trim() === b.price.trim();

export const OUTDATED_AREA = "This learning area is no longer on your Coach profile. Add it to your profile again, or choose another one.";
export const OUTDATED_LOCATION = "This location is no longer supported. Choose another location, or change the format to Online.";

/** No place is installed, so there is nothing to choose from. */
export const LOCATION_NONE = "Locations can't be chosen yet. Choose Online, or keep this service unpublished until locations are available.";
const LOCATION_UNAVAILABLE = "Locations can't be checked right now. Try again later, or change the format to Online.";

/** Text left in the skill field: neither dropped nor saved until the Coach decides (FR-026). */
export function unaddedSkill(text: string): ServiceErrors {
  const typed = normalizeSkill(text);
  return typed ? { skills: `You typed “${typed}” but haven't added it. Add it, or clear the field.` } : {};
}

export type FormContext = {
  /** The learning areas on the Coach profile. */
  declaredAreas: readonly string[];
  /** Supported places; null while unknown, when an outdated location is left to the backend. */
  locations: readonly LocationArea[] | null;
  /** The places could not be loaded. */
  locationsFailed?: boolean;
};

const isSupported = (place: ServiceLocation, areas: readonly LocationArea[]) => {
  const area = areas.find((a) => a.id === place.area.id);
  return !!area && (place.city === null || area.cities.some((c) => c.id === place.city?.id));
};

/** Supplied values that are invalid in every status, plus the title that every save needs. */
export function invalidValues(form: ServiceForm): ServiceErrors {
  const errors: ServiceErrors = {};
  const title = countCodePoints(form.title);
  if (title === 0) errors.title = "Enter a service title.";
  else if (title < LIMITS.title.min || title > LIMITS.title.max) errors.title = "Use 5 to 80 characters for the title.";
  if (countCodePoints(form.description, true) > LIMITS.description.max) errors.description = "Keep the description to 2,000 characters or fewer.";
  if (countCodePoints(form.preparation, true) > LIMITS.preparation.max) errors.preparation = "Keep this to 1,000 characters or fewer.";

  const outcomes = outcomeList(form.outcomes);
  const wrong = outcomes.findIndex((o) => countCodePoints(o) < LIMITS.outcome.min || countCodePoints(o) > LIMITS.outcome.max);
  if (outcomes.length > LIMITS.outcomes.max) errors.outcomes = "Add up to 5 learning outcomes.";
  else if (wrong >= 0) errors.outcomes = `Outcome ${wrong + 1}: Use 5 to 200 characters for each learning outcome.`;

  if (form.price.trim()) {
    const price = checkPrice(form.price);
    if (!price.ok) errors.price = price.message;
  }
  return errors;
}

/** Everything that prevents publication: what is missing, invalid or outdated. */
export function publicationProblems(form: ServiceForm, { declaredAreas, locations, locationsFailed }: FormContext): ServiceErrors {
  const missing: ServiceErrors = {};
  if (!form.learning_area) missing.learning_area = "Choose a learning area.";
  else if (!declaredAreas.includes(form.learning_area)) missing.learning_area = OUTDATED_AREA;
  const description = countCodePoints(form.description, true);
  if (description === 0) missing.description = "Write a description.";
  else if (description < LIMITS.description.min) missing.description = "Use 40 to 2,000 characters for the description.";
  if (form.skills.length === 0) missing.skills = "Add at least one skill or topic.";
  if (!form.experience_level) missing.experience_level = "Choose an experience level.";
  if (outcomeList(form.outcomes).length === 0) missing.outcomes = "Add at least one learning outcome.";
  if (!form.delivery_format) missing.delivery_format = "Choose a session format.";
  if (needsLocation(form.delivery_format)) {
    if (!form.location) {
      missing.location = locationsFailed ? LOCATION_UNAVAILABLE : locations?.length === 0 ? LOCATION_NONE : "Choose a province or area, and a city or municipality.";
    } else if (locations && !isSupported(form.location, locations)) missing.location = OUTDATED_LOCATION;
    else if (!form.location.city) missing.location = "Choose a city or municipality.";
  }
  if (!form.duration_minutes) missing.duration_minutes = "Choose a session duration.";
  if (!form.price.trim()) missing.price = "Enter a price.";
  return { ...missing, ...invalidValues(form) };
}

/** Why a skill can't be added, or null (FR-009: 2 to 50 characters, unique ignoring case, at most 8). */
export function skillProblem(skills: readonly string[], value: string): string | null {
  const length = countCodePoints(value);
  if (length < LIMITS.skill.min || length > LIMITS.skill.max) return "Use 2 to 50 characters for each skill or topic.";
  if (skills.some((s) => skillKey(s) === skillKey(value))) return "Each skill or topic can be added once.";
  if (skills.length >= LIMITS.skills.max) return "Add up to 8 skills or topics.";
  return null;
}

/** Splits a 422 into field messages and anything that belongs to no field. List entries keep their position. */
export function mapServiceErrors(errors: Record<string, string[]> | undefined): { fields: ServiceErrors; other: string[] } {
  const fields: ServiceErrors = {};
  const other: string[] = [];
  for (const [key, [message]] of Object.entries(errors ?? {})) {
    if (!message) continue;
    const [, field, index] = /^fields\.([a-z_]+)(?:\.(\d+))?$/.exec(key) ?? [];
    if (!field || !(field in FIELD_ID)) other.push(message);
    else fields[field as ServiceFieldKey] ??= index === undefined ? message : `${field === "skills" ? "Skill or topic" : "Outcome"} ${Number(index) + 1}: ${message}`;
  }
  return { fields, other };
}
