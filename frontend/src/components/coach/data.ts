// Illustrative options for the Coach onboarding UI prototype (Feature 002, pre-specification). None of these lists
// is an approved taxonomy or business rule: they exist only to demonstrate the proposed experience and will be
// replaced by whatever the formal specification defines.

export const LANGUAGES = [
  "English",
  "Filipino",
  "Cebuano",
  "Ilocano",
  "Hiligaynon",
  "Waray",
  "Spanish",
  "Japanese",
  "Korean",
  "Mandarin",
] as const;

/** Example skills per learning area (labels match the areas shown on Home). */
export const SUGGESTED_SKILLS: Record<string, string[]> = {
  Academics: ["Mathematics", "Science", "English", "Filipino", "Test preparation", "Study skills"],
  Technology: ["Web development", "Python", "Data analysis", "Spreadsheets", "UI design"],
  Languages: ["English conversation", "Japanese", "Korean", "Spanish", "Business writing"],
  "Creative Skills": ["Drawing", "Guitar", "Piano", "Creative writing", "Photography"],
  "Career & Business": ["Public speaking", "Resume writing", "Digital marketing", "Bookkeeping", "Entrepreneurship"],
  "Gaming & Hobbies": ["Chess", "Cooking", "Baking", "Crochet", "Game strategy"],
};

export const LIMITS = {
  headline: 80,
  bioMin: 40,
  bio: 600,
  skill: 40,
  skills: 12,
  experience: 400,
  education: 200,
  certifications: 300,
  links: 3,
} as const;

export type Draft = {
  /** Temporary object URL for a local preview only. The file is never read, stored or uploaded. */
  photoUrl: string | null;
  headline: string;
  bio: string;
  languages: string[];
  categories: string[];
  skills: string[];
  experience: string;
  education: string;
  certifications: string;
  links: string[];
};

export const EMPTY_DRAFT: Draft = {
  photoUrl: null,
  headline: "",
  bio: "",
  languages: [],
  categories: [],
  skills: [],
  experience: "",
  education: "",
  certifications: "",
  links: [""],
};

export type StepErrors = Partial<Record<"photo" | "headline" | "bio" | "languages" | "categories" | "skills" | "links", string>>;

/** Demonstration-only checks so the flow feels real. The backend will own authoritative validation later. */
export function validateStep(step: number, d: Draft): StepErrors {
  const e: StepErrors = {};
  if (step === 0) {
    const headline = d.headline.trim();
    if (!headline) e.headline = "Add a headline so learners know what you coach.";
    else if (headline.length > LIMITS.headline) e.headline = `Keep your headline to ${LIMITS.headline} characters or fewer.`;
    const bio = d.bio.trim();
    if (bio.length < LIMITS.bioMin) e.bio = `Write at least ${LIMITS.bioMin} characters about yourself.`;
    else if (bio.length > LIMITS.bio) e.bio = `Keep your introduction to ${LIMITS.bio} characters or fewer.`;
    if (d.languages.length === 0) e.languages = "Choose at least one language you can coach in.";
  }
  if (step === 1) {
    if (d.categories.length === 0) e.categories = "Choose at least one learning area.";
    if (d.skills.length === 0) e.skills = "Add at least one subject or skill.";
  }
  if (step === 2) {
    const bad = d.links.map((l) => l.trim()).filter(Boolean).find((l) => !/^https?:\/\/[^\s.]+\.[^\s]+$/i.test(l));
    if (bad) e.links = "Links should be full web addresses starting with http:// or https://";
  }
  return e;
}
