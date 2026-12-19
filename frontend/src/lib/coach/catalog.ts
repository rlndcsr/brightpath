// Supported Coach catalogs (specs/002-coach-onboarding/contracts/coach-api.md §8; FR-017, FR-019; research R11).
// The frontend keeps this typed copy for display and immediate feedback only: the backend validates every value
// against its own enums, and the contract document is the shared reference.

export type Option = { code: string; label: string };

/** FR-019: 16 languages (BCP 47 codes), Philippine languages first, then international ones. */
export const LANGUAGES: readonly Option[] = [
  { code: "fil", label: "Filipino" },
  { code: "ceb", label: "Cebuano" },
  { code: "hil", label: "Hiligaynon" },
  { code: "ilo", label: "Ilocano" },
  { code: "war", label: "Waray" },
  { code: "pam", label: "Kapampangan" },
  { code: "bik", label: "Bikol" },
  { code: "pag", label: "Pangasinan" },
  { code: "en", label: "English" },
  { code: "cmn", label: "Mandarin Chinese" },
  { code: "ja", label: "Japanese" },
  { code: "ko", label: "Korean" },
  { code: "es", label: "Spanish" },
  { code: "fr", label: "French" },
  { code: "de", label: "German" },
  { code: "ar", label: "Arabic" },
];

/** FR-017: exactly six learning areas. Labels match the areas shown on Home. */
export const LEARNING_AREAS: readonly Option[] = [
  { code: "academics", label: "Academics" },
  { code: "technology", label: "Technology" },
  { code: "languages", label: "Languages" },
  { code: "creative_skills", label: "Creative Skills" },
  { code: "career_business", label: "Career & Business" },
  { code: "gaming_hobbies", label: "Gaming & Hobbies" },
];

/**
 * Suggested skills per learning area: an interface convenience only (FR-018, BL-2). The API has no notion of a
 * suggested skill, and every skill passes the same rules as a custom one.
 */
export const SUGGESTED_SKILLS: Readonly<Record<string, readonly string[]>> = {
  academics: ["Mathematics", "Science", "English", "Filipino", "Test preparation", "Study skills"],
  technology: ["Web development", "Python", "Data analysis", "Spreadsheets", "UI design"],
  languages: ["English conversation", "Japanese", "Korean", "Spanish", "Business writing"],
  creative_skills: ["Drawing", "Guitar", "Piano", "Creative writing", "Photography"],
  career_business: ["Public speaking", "Resume writing", "Digital marketing", "Bookkeeping", "Entrepreneurship"],
  gaming_hobbies: ["Chess", "Cooking", "Baking", "Crochet", "Game strategy"],
};

const label = (list: readonly Option[], code: string) => list.find((o) => o.code === code)?.label ?? code;

export const languageLabel = (code: string) => label(LANGUAGES, code);
export const learningAreaLabel = (code: string) => label(LEARNING_AREAS, code);
