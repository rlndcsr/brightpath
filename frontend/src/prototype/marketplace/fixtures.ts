/**
 * PRESENTATION PROTOTYPE: FICTIONAL DATA ONLY (Feature 004 marketplace preview, not the production implementation).
 *
 * Every Coach, credential, price, rating and review below is invented for a CEO/PM walkthrough. None of it describes a
 * real person, a real BrightPath account or an approved business rule, and none of it is verified by BrightPath.
 * This module is reachable only through the gated routes in `app/(dashboard)/discover` (development server plus
 * BRIGHTPATH_MARKETPLACE_PROTOTYPE=1); production builds never import it.
 */

export type AreaKey = "academics" | "technology" | "languages" | "creative" | "career" | "gaming";
export type SessionFormat = "online" | "in-person";

export const AREAS: { key: AreaKey; label: string; icon: AreaKey }[] = [
  { key: "academics", label: "Academics", icon: "academics" },
  { key: "technology", label: "Technology", icon: "technology" },
  { key: "languages", label: "Languages", icon: "languages" },
  { key: "creative", label: "Creative Skills", icon: "creative" },
  { key: "career", label: "Career & Business", icon: "career" },
  { key: "gaming", label: "Gaming & Hobbies", icon: "gaming" },
];

export const FORMAT_LABEL: Record<SessionFormat, string> = { online: "Online", "in-person": "Face-to-face" };

export type SampleService = {
  id: string;
  title: string;
  summary: string;
  minutes: number;
  formats: SessionFormat[];
  /** Illustrative price in PHP per session. */
  price: number;
};

export type SampleReview = { author: string; when: string; rating: number; text: string };

export type SampleCoach = {
  slug: string;
  firstName: string;
  lastName: string;
  headline: string;
  area: AreaKey;
  skills: string[];
  languages: string[];
  intro: string;
  about: string[];
  experience: string[];
  formats: SessionFormat[];
  /** City for face-to-face sessions, when offered. */
  city?: string;
  rating: number;
  reviewCount: number;
  services: SampleService[];
  reviews: SampleReview[];
};

export const SAMPLE_COACHES: SampleCoach[] = [
  {
    slug: "andrea-villanueva",
    firstName: "Andrea",
    lastName: "Villanueva",
    headline: "Math and physics for senior high and college entrance exams",
    area: "academics",
    skills: ["Algebra", "Calculus", "Physics", "Entrance exam review"],
    languages: ["English", "Filipino"],
    intro: "Patient, step-by-step problem solving that turns formulas into something you can explain yourself.",
    about: [
      "I help senior high students make sense of algebra, calculus and physics, one worked example at a time.",
      "Sessions start from where you are: we pick the topics that worry you most and practise until they feel routine.",
    ],
    experience: ["Eight years tutoring senior high and first-year college students", "BS Mathematics", "Former review-centre instructor for entrance exams"],
    formats: ["online", "in-person"],
    city: "Quezon City",
    rating: 4.9,
    reviewCount: 42,
    services: [
      { id: "math-1on1", title: "Math or physics tutorial", summary: "Homework help, concept review or exam practice.", minutes: 60, formats: ["online", "in-person"], price: 600 },
      { id: "entrance-review", title: "Entrance exam review", summary: "Timed practice sets with a walk-through of every answer.", minutes: 90, formats: ["online", "in-person"], price: 900 },
    ],
    reviews: [
      { author: "Bianca R.", when: "2 weeks ago", rating: 5, text: "Calculus finally clicked. She never rushed me and always checked I could solve it alone." },
      { author: "Josh M.", when: "1 month ago", rating: 5, text: "The timed practice sets made the real exam feel familiar." },
    ],
  },
  {
    slug: "katrina-bautista",
    firstName: "Katrina",
    lastName: "Bautista",
    headline: "Chemistry and biology for senior high and pre-med students",
    area: "academics",
    skills: ["Chemistry", "Biology", "Study planning"],
    languages: ["English", "Filipino", "Cebuano"],
    intro: "Clear explanations, simple diagrams and a study plan you can actually keep.",
    about: [
      "I coach senior high and pre-med students through chemistry and biology, with a focus on understanding over memorising.",
      "Every session ends with a short plan for the week, so progress continues between lessons.",
    ],
    experience: ["Six years coaching science students", "BS Biology, currently in medical school", "Peer tutor for organic chemistry"],
    formats: ["online"],
    rating: 4.8,
    reviewCount: 25,
    services: [
      { id: "science-1on1", title: "Chemistry or biology tutorial", summary: "Concept review, problem sets and lab report feedback.", minutes: 60, formats: ["online"], price: 700 },
      { id: "study-plan", title: "Study plan session", summary: "Map your syllabus into a realistic weekly plan.", minutes: 45, formats: ["online"], price: 500 },
    ],
    reviews: [
      { author: "Nica P.", when: "3 weeks ago", rating: 5, text: "Her diagrams made stoichiometry simple. I passed my long test!" },
      { author: "Enzo D.", when: "2 months ago", rating: 4, text: "Very organised. The weekly plan kept me on track." },
    ],
  },
  {
    slug: "paolo-reyes",
    firstName: "Paolo",
    lastName: "Reyes",
    headline: "Web developer teaching Python and JavaScript from the first line of code",
    area: "technology",
    skills: ["Python", "JavaScript", "React", "Git"],
    languages: ["English", "Filipino"],
    intro: "Build something real in your first month, then learn why it works.",
    about: [
      "I am a full-stack developer who enjoys teaching beginners and career shifters.",
      "We learn by building small projects together, with code reviews that explain the why behind every change.",
    ],
    experience: ["Seven years as a professional web developer", "Bootcamp mentor for career shifters", "BS Computer Science"],
    formats: ["online"],
    rating: 4.8,
    reviewCount: 31,
    services: [
      { id: "coding-1on1", title: "Coding session", summary: "Learn Python or JavaScript through guided exercises.", minutes: 60, formats: ["online"], price: 850 },
      { id: "project-mentoring", title: "Project mentoring", summary: "Review and improve a project you are building.", minutes: 90, formats: ["online"], price: 1400 },
    ],
    reviews: [
      { author: "Carla T.", when: "1 week ago", rating: 5, text: "I built my first portfolio site in three sessions. His code reviews are gold." },
      { author: "Marco L.", when: "1 month ago", rating: 5, text: "Explains Git better than any video I have watched." },
    ],
  },
  {
    slug: "lara-gonzales",
    firstName: "Lara",
    lastName: "Gonzales",
    headline: "Data analysis with Excel, SQL and dashboards for working professionals",
    area: "technology",
    skills: ["Excel", "SQL", "Data visualisation"],
    languages: ["English", "Filipino"],
    intro: "Practical data skills you can use at work on Monday.",
    about: [
      "I help analysts, admins and small-business owners get more out of their data.",
      "Bring a real spreadsheet (with sensitive details removed) and we will clean it, query it and chart it together.",
    ],
    experience: ["Five years as a data analyst", "Corporate trainer for spreadsheet skills"],
    formats: ["online", "in-person"],
    city: "Makati",
    rating: 4.7,
    reviewCount: 18,
    services: [
      { id: "excel-sql", title: "Excel or SQL session", summary: "Formulas, pivot tables or your first SQL queries.", minutes: 60, formats: ["online", "in-person"], price: 950 },
      { id: "dashboard-clinic", title: "Dashboard clinic", summary: "Turn a messy report into a clear one-page dashboard.", minutes: 90, formats: ["online"], price: 1500 },
    ],
    reviews: [
      { author: "Ramon V.", when: "3 weeks ago", rating: 5, text: "Saved me hours every week with three formulas." },
      { author: "Tess G.", when: "2 months ago", rating: 4, text: "Clear and practical. Would like more SQL practice next time." },
    ],
  },
  {
    slug: "mika-dela-cruz",
    firstName: "Mika",
    lastName: "Dela Cruz",
    headline: "IELTS preparation and confident conversational English",
    area: "languages",
    skills: ["IELTS speaking", "Business English", "Pronunciation"],
    languages: ["English", "Filipino"],
    intro: "Speak with confidence, from small talk to your IELTS speaking test.",
    about: [
      "I coach learners preparing for IELTS, job interviews abroad or everyday conversations at work.",
      "Sessions are mostly speaking practice, with friendly, specific feedback on fluency and pronunciation.",
    ],
    experience: ["Nine years teaching English to adult learners", "Certificate in English language teaching", "Former call-centre communications trainer"],
    formats: ["online"],
    rating: 4.9,
    reviewCount: 57,
    services: [
      { id: "conversation", title: "Conversation practice", summary: "Guided speaking practice on topics you choose.", minutes: 60, formats: ["online"], price: 700 },
      { id: "ielts-mock", title: "IELTS speaking mock test", summary: "A full mock interview with band-style feedback.", minutes: 75, formats: ["online"], price: 1000 },
    ],
    reviews: [
      { author: "Angelo S.", when: "5 days ago", rating: 5, text: "The mock tests calmed my nerves. I felt ready on the day." },
      { author: "Rhea C.", when: "3 weeks ago", rating: 5, text: "Warm, encouraging and very specific with feedback." },
    ],
  },
  {
    slug: "hiroshi-tan",
    firstName: "Hiroshi",
    lastName: "Tan",
    headline: "Japanese for beginners through JLPT N3",
    area: "languages",
    skills: ["Japanese", "JLPT N5–N3", "Kanji"],
    languages: ["English", "Filipino", "Japanese"],
    intro: "Structured Nihongo lessons with plenty of speaking from day one.",
    about: [
      "I teach Japanese to students, travellers and professionals preparing for work in Japan.",
      "Lessons follow the JLPT levels, with speaking and listening practice built into every session.",
    ],
    experience: ["Lived and worked in Osaka for six years", "Five years teaching Japanese to Filipino learners"],
    formats: ["online", "in-person"],
    city: "Pasig",
    rating: 4.7,
    reviewCount: 22,
    services: [
      { id: "nihongo", title: "Japanese lesson", summary: "Grammar, vocabulary and speaking for your JLPT level.", minutes: 60, formats: ["online", "in-person"], price: 750 },
    ],
    reviews: [
      { author: "Lea F.", when: "1 month ago", rating: 5, text: "Passed N5 after four months. The kanji routine really works." },
      { author: "Ivan B.", when: "2 months ago", rating: 4, text: "Fun lessons with lots of real-life examples." },
    ],
  },
  {
    slug: "bea-mendoza",
    firstName: "Bea",
    lastName: "Mendoza",
    headline: "Watercolour and illustration for complete beginners",
    area: "creative",
    skills: ["Watercolour", "Sketching", "Digital illustration"],
    languages: ["English", "Filipino", "Cebuano"],
    intro: "A relaxed studio pace: learn the basics, then find your own style.",
    about: [
      "I am an illustrator who loves helping beginners pick up a brush without fear.",
      "We start with simple exercises and build towards a finished piece you are proud to share.",
    ],
    experience: ["Freelance illustrator for children's books", "Community art workshop facilitator"],
    formats: ["online", "in-person"],
    city: "Cebu City",
    rating: 4.8,
    reviewCount: 19,
    services: [
      { id: "art-1on1", title: "Art session", summary: "Watercolour or sketching basics at your own pace.", minutes: 60, formats: ["online", "in-person"], price: 550 },
      { id: "studio-day", title: "Weekend studio session", summary: "A longer session to complete one finished piece.", minutes: 120, formats: ["in-person"], price: 1200 },
    ],
    reviews: [
      { author: "Mae L.", when: "2 weeks ago", rating: 5, text: "So calming. I finished my first landscape in the studio session." },
      { author: "Gio A.", when: "1 month ago", rating: 4, text: "Great tips on colour mixing." },
    ],
  },
  {
    slug: "carlo-navarro",
    firstName: "Carlo",
    lastName: "Navarro",
    headline: "Guitar and music theory, from first chords to songwriting",
    area: "creative",
    skills: ["Guitar", "Music theory", "Songwriting"],
    languages: ["English", "Filipino"],
    intro: "Play songs you love in your first lessons, and understand the theory behind them.",
    about: [
      "I teach acoustic and electric guitar to beginners and returning players.",
      "Each lesson mixes technique, a song you choose and just enough theory to make it stick.",
    ],
    experience: ["Session guitarist and music teacher for ten years", "Music school instructor"],
    formats: ["online", "in-person"],
    city: "Pasig",
    rating: 4.6,
    reviewCount: 27,
    services: [
      { id: "guitar", title: "Guitar lesson", summary: "Chords, strumming, technique and a song of your choice.", minutes: 60, formats: ["online", "in-person"], price: 500 },
    ],
    reviews: [
      { author: "Pia N.", when: "3 weeks ago", rating: 5, text: "Playing my favourite OPM songs after a month!" },
      { author: "Dan R.", when: "2 months ago", rating: 4, text: "Good balance of theory and fun." },
    ],
  },
  {
    slug: "isabel-garcia",
    firstName: "Isabel",
    lastName: "Garcia",
    headline: "Career coaching for interviews, CVs and first promotions",
    area: "career",
    skills: ["Interview practice", "CV writing", "Career planning"],
    languages: ["English", "Filipino"],
    intro: "Walk into your next interview prepared, with a CV that tells your story.",
    about: [
      "I coach graduates and mid-career professionals preparing for interviews and career moves.",
      "We practise real questions, sharpen your CV and plan the next step together.",
    ],
    experience: ["Twelve years in recruitment and HR", "Certified career coach (self-reported)"],
    formats: ["online"],
    rating: 4.9,
    reviewCount: 36,
    services: [
      { id: "mock-interview", title: "Mock interview", summary: "Realistic interview practice with detailed feedback.", minutes: 60, formats: ["online"], price: 1200 },
      { id: "cv-review", title: "CV review", summary: "Line-by-line improvements to your CV and cover letter.", minutes: 45, formats: ["online"], price: 800 },
    ],
    reviews: [
      { author: "Kevin O.", when: "1 week ago", rating: 5, text: "Got the job offer two weeks after our mock interviews." },
      { author: "Sam Y.", when: "1 month ago", rating: 5, text: "My CV is half as long and twice as strong." },
    ],
  },
  {
    slug: "joanna-lim",
    firstName: "Joanna",
    lastName: "Lim",
    headline: "Chess coaching for beginners and club players",
    area: "gaming",
    skills: ["Openings", "Tactics", "Endgames"],
    languages: ["English", "Filipino"],
    intro: "Stronger moves through patterns, puzzles and reviewing your own games.",
    about: [
      "I coach children and adults who want to enjoy chess more and win more often.",
      "We review your games together and build a short daily puzzle habit.",
    ],
    experience: ["Club tournament player for fifteen years", "School chess club coach"],
    formats: ["online"],
    rating: 4.9,
    reviewCount: 48,
    services: [
      { id: "chess", title: "Chess lesson", summary: "Tactics, openings or a review of your recent games.", minutes: 60, formats: ["online"], price: 450 },
    ],
    reviews: [
      { author: "Leo T.", when: "4 days ago", rating: 5, text: "My son looks forward to every lesson." },
      { author: "Ria M.", when: "1 month ago", rating: 5, text: "Game reviews showed me exactly what to fix." },
    ],
  },
];

export const coachName = (c: SampleCoach) => `${c.firstName} ${c.lastName}`;
export const fromPrice = (c: SampleCoach) => Math.min(...c.services.map((s) => s.price));
export const areaLabel = (key: AreaKey) => AREAS.find((a) => a.key === key)?.label ?? key;
export const findCoach = (slug: string) => SAMPLE_COACHES.find((c) => c.slug === slug);

const peso = new Intl.NumberFormat("en-PH", { style: "currency", currency: "PHP", maximumFractionDigits: 0 });
export const formatPeso = (amount: number) => peso.format(amount);
export const formatMinutes = (minutes: number) =>
  minutes % 60 === 0 ? `${minutes / 60} hour${minutes === 60 ? "" : "s"}` : minutes > 60 ? `${Math.floor(minutes / 60)} h ${minutes % 60} min` : `${minutes} min`;
