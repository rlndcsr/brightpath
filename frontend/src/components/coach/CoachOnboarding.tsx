"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { useAuth } from "@/components/auth/AuthProvider";
import { AREAS } from "@/components/dashboard/HomeView";
import { Icon, type IconName } from "@/components/dashboard/icons";
import { initials } from "@/lib/initials";
import { CoachPreviewCard } from "./CoachPreviewCard";
import { useCoachWorkspace } from "./CoachWorkspace";
import { LANGUAGES, LIMITS, SUGGESTED_SKILLS, validateStep, type Draft, type StepErrors } from "./data";
import { ChoiceGroup, Chip, TagInput, TextField } from "./fields";

/**
 * Coach setup flow — UI-only exploratory implementation (Feature 002, before specification; approved by the
 * developer for stakeholder demos on 2026-12-09/10). The draft lives in the session-only CoachWorkspace context:
 * nothing is sent to the backend or written to browser storage, no file is uploaded, and completing setup grants no
 * role or capability. Once completed in this session, the page opens on the review step and acts as "My Coach
 * Profile". Steps, fields, limits and copy are proposals for stakeholder feedback, not approved business requirements.
 */

const STEPS: { title: string; short: string; intro: string }[] = [
  {
    title: "Professional profile",
    short: "Profile",
    intro: "Introduce yourself the way you'd like learners to see you.",
  },
  {
    title: "Expertise and skills",
    short: "Expertise",
    intro: "Choose the areas you'd like to coach in and the subjects and skills you can share.",
  },
  {
    title: "Experience and qualifications",
    short: "Experience",
    intro: "Optional details that help learners understand your background.",
  },
  {
    title: "Review and preview",
    short: "Review",
    intro: "Check your details and see how your Coach profile could look to learners.",
  },
];

/** Where focus goes when a step's validation fails, by error key. */
const ERROR_TARGET: Record<keyof StepErrors, string> = {
  photo: "co-photo",
  headline: "co-headline",
  bio: "co-bio",
  languages: "co-languages",
  categories: "co-categories",
  skills: "co-skills",
  links: "co-link-0",
};

const card = "rounded-[28px] bg-white ring-1 ring-navy/8 shadow-[0_1px_2px_rgb(27_37_80/0.05),0_14px_40px_rgb(27_37_80/0.07)]";

export function CoachOnboarding() {
  const { user } = useAuth();
  const router = useRouter();
  const workspace = useCoachWorkspace();
  const { draft, completed } = workspace;
  // After setup, this page is "My Coach Profile": it opens on the review step with every step reachable.
  const editing = completed;
  const [phase, setPhase] = useState<"intro" | "steps" | "done">(completed ? "steps" : "intro");
  const [step, setStep] = useState(completed ? STEPS.length - 1 : 0);
  const [reached, setReached] = useState(completed ? STEPS.length - 1 : 0);
  const [errors, setErrors] = useState<StepErrors>({});
  // The summary appears after a blocked Continue and counts the errors still shown, so it shrinks as fields are
  // corrected (each edit clears that field's error) and disappears when none remain.
  const [summary, setSummary] = useState(false);
  const remaining = Object.keys(errors).length;
  const status = summary && remaining > 0 ? `${remaining === 1 ? "One item needs" : `${remaining} items need`} attention before you continue.` : "";
  const headingRef = useRef<HTMLHeadingElement>(null);
  const navigated = useRef(false);

  // After moving between screens, put keyboard and screen-reader focus on the new heading.
  useEffect(() => {
    if (navigated.current) headingRef.current?.focus();
  }, [phase, step]);

  if (!user) return null;
  const firstName = user.profile?.first_name ?? "";
  const lastName = user.profile?.last_name ?? "";

  function clearErrors(keys: string[]) {
    setErrors((prev) => {
      const next = { ...prev };
      for (const key of keys) delete next[(key === "photoUrl" ? "photo" : key) as keyof StepErrors];
      return next;
    });
  }

  function update(patch: Partial<Draft>) {
    workspace.update(patch);
    clearErrors(Object.keys(patch));
  }

  function setPhoto(url: string | null) {
    workspace.setPhoto(url);
    clearErrors(["photo"]);
  }

  function showErrors(at: number, found: StepErrors) {
    navigated.current = false;
    setStep(at);
    setErrors(found);
    setSummary(true);
    const keys = Object.keys(found) as (keyof StepErrors)[];
    requestAnimationFrame(() => document.getElementById(ERROR_TARGET[keys[0]])?.focus());
  }

  /** Moves to a step. Moving forward checks every step in between, so nothing is skipped. */
  function goTo(target: number) {
    for (let s = step; s < target; s++) {
      const found = validateStep(s, draft);
      if (Object.keys(found).length > 0) return showErrors(s, found);
    }
    navigated.current = true;
    setErrors({});
    setSummary(false);
    setStep(target);
    setReached((r) => Math.max(r, target));
  }

  function start() {
    navigated.current = true;
    setPhase("steps");
  }

  function finish() {
    if (editing) return router.push("/coach/dashboard");
    workspace.complete();
    navigated.current = true;
    setPhase("done");
  }

  if (phase === "intro") return <Intro headingRef={headingRef} onStart={start} />;

  if (phase === "done") {
    return (
      <div className="rise grid w-full items-start gap-6 pb-16 pt-6 sm:pt-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,400px)]">
        <section aria-labelledby="done-heading" className={`${card} p-6 sm:p-10`}>
          <span aria-hidden="true" className="inline-flex size-14 items-center justify-center rounded-2xl bg-mint-soft/70 text-navy">
            <Icon name="check" size={28} />
          </span>
          <h1
            id="done-heading"
            ref={headingRef}
            tabIndex={-1}
            className="mt-5 text-balance font-serif text-[32px] font-medium leading-[1.1] tracking-[-0.02em] text-navy sm:text-[40px]"
          >
            Welcome to your Coach workspace, <em className="font-semibold wrap-anywhere">{firstName}</em>
          </h1>
          <p className="mt-3 max-w-[560px] text-[16px] leading-[1.6] text-ink">
            Your Coach setup is complete. Your dashboard walks you through what comes next, from creating your first
            service to setting your availability.
          </p>
          <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <Link href="/coach/dashboard" className="btn btn-primary gap-2">
              Go to Coach Dashboard
              <Icon name="arrowRight" size={18} className="arrow" />
            </Link>
            <button
              type="button"
              onClick={() => {
                navigated.current = true;
                setPhase("steps");
              }}
              className="btn btn-secondary ring-1 ring-navy/10"
            >
              Review my profile
            </button>
          </div>
        </section>
        <CoachPreviewCard draft={draft} firstName={firstName} lastName={lastName} />
      </div>
    );
  }

  const meta = STEPS[step];
  const review = step === STEPS.length - 1;

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p className="text-[13px] font-semibold uppercase tracking-[0.06em] text-ink">{editing ? "My Coach Profile" : "Become a Coach"}</p>
          <p className="mt-1 text-[15px] text-ink">
            Step {step + 1} of {STEPS.length} · <span className="font-semibold text-navy">{meta.title}</span>
          </p>
        </div>
        <Link
          href={editing ? "/coach/dashboard" : "/home"}
          className="rounded-full! px-3 py-2 text-[14px] font-semibold text-navy/75 hover:bg-navy/5 hover:text-navy"
        >
          {editing ? "Back to Overview" : "Exit setup"}
        </Link>
      </div>

      <Stepper step={step} reached={reached} onSelect={goTo} />

      <div className={`mt-6 grid items-start gap-6 ${review ? "lg:grid-cols-[minmax(0,1fr)_minmax(0,420px)]" : "lg:grid-cols-[minmax(0,1fr)_minmax(0,360px)]"}`}>
        <section aria-labelledby="step-heading" className={`${card} p-5 sm:p-8`}>
          <h1
            id="step-heading"
            ref={headingRef}
            tabIndex={-1}
            className="font-serif text-[28px] font-medium leading-[1.12] tracking-[-0.02em] text-navy sm:text-[32px]"
          >
            {meta.title}
          </h1>
          <p className="mt-1.5 text-[15px] leading-[1.55] text-ink">{meta.intro}</p>

          <form
            noValidate
            aria-labelledby="step-heading"
            onSubmit={(e) => {
              e.preventDefault();
              if (review) finish();
              else goTo(step + 1);
            }}
            className="mt-7"
          >
            {step === 0 && (
              <ProfileStep draft={draft} errors={errors} update={update} setPhoto={setPhoto} firstName={firstName} lastName={lastName} onPhotoError={(m) => setErrors((e) => ({ ...e, photo: m }))} />
            )}
            {step === 1 && <ExpertiseStep draft={draft} errors={errors} update={update} />}
            {step === 2 && <ExperienceStep draft={draft} errors={errors} update={update} />}
            {step === 3 && <ReviewStep draft={draft} onEdit={goTo} />}

            <div role="status" className={status ? "mt-6" : undefined}>
              {status && (
                <p className="flex items-start gap-2.5 rounded-2xl bg-sky-pale/70 px-4 py-3 text-[14px] leading-snug text-navy ring-1 ring-sky/60">
                  <Icon name="info" size={18} className="mt-px shrink-0" />
                  {status}
                </p>
              )}
            </div>

            <div className="mt-8 flex flex-col-reverse gap-3 border-t border-navy/8 pt-6 sm:flex-row sm:items-center sm:justify-between">
              <button
                type="button"
                onClick={() => {
                  if (step === 0) {
                    navigated.current = true;
                    setPhase("intro");
                  } else goTo(step - 1);
                }}
                className="btn btn-secondary ring-1 ring-navy/10"
              >
                <Icon name="chevronLeft" size={18} />
                {step === 0 ? "Introduction" : "Back"}
              </button>
              <button type="submit" className="btn btn-primary">
                {review ? (editing ? "Done" : "Complete setup") : `Continue to ${STEPS[step + 1].short}`}
                <Icon name={review ? "check" : "arrowRight"} size={18} className={review ? undefined : "arrow"} />
              </button>
            </div>
          </form>
        </section>

        <aside aria-label="Profile preview" className={review ? "lg:sticky lg:top-24" : "hidden lg:sticky lg:top-24 lg:block"}>
          <p className="mb-3 flex items-center gap-2 text-[13px] font-semibold uppercase tracking-[0.06em] text-ink">
            {review ? "Your Coach profile preview" : "Live preview"}
          </p>
          <CoachPreviewCard draft={draft} firstName={firstName} lastName={lastName} compact={!review} />
          <p className="mt-3 text-[13px] leading-snug text-ink">How your Coach profile could appear to learners.</p>
        </aside>
      </div>
    </div>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Introduction

const VALUES: { title: string; body: string; icon: IconName; tint: string }[] = [
  {
    title: "Share your knowledge and skills",
    body: "From school subjects to creative hobbies, turn what you know into guidance that helps someone else grow.",
    icon: "academics",
    tint: "bg-sky-pale",
  },
  {
    title: "Connect with learners",
    body: "Reach people who want to learn the subjects and skills you can share, at their own pace.",
    icon: "messages",
    tint: "bg-mint-soft/60",
  },
  {
    title: "Build your coaching presence",
    body: "Present your expertise, experience and qualifications in one clear, professional profile.",
    icon: "grow",
    tint: "bg-peach-soft/60",
  },
];

function Intro({ headingRef, onStart }: { headingRef: React.RefObject<HTMLHeadingElement | null>; onStart: () => void }) {
  return (
    <div className="rise w-full pb-16 pt-6 sm:pt-8">
      <section aria-labelledby="intro-heading" className="relative overflow-hidden rounded-[28px] bg-navy px-6 py-9 text-white sm:px-10 sm:py-12">
        <IntroArt />
        <div className="relative max-w-[600px]">
          <p className="inline-flex items-center gap-2 rounded-full bg-white/12 px-3 py-1 text-[12px] font-semibold uppercase tracking-[0.08em] text-white">
            <Icon name="coach" size={16} />
            Become a Coach
          </p>
          <h1
            id="intro-heading"
            ref={headingRef}
            tabIndex={-1}
            className="mt-5 text-balance font-serif text-[34px] font-medium leading-[1.06] tracking-[-0.025em] sm:text-[46px]"
          >
            Share what you know. <em className="font-semibold">Become a BrightPath Coach.</em>
          </h1>
          <p className="mt-4 text-pretty text-[16px] leading-[1.6] text-white/85 sm:text-[17px]">
            BrightPath Coaches help people learn across academics, technology, languages, creative skills, careers and
            hobbies. Set up a coaching profile that shows learners who you are and how you can help.
          </p>
          <div className="mt-7 flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-5">
            <button type="button" onClick={onStart} className="btn btn-secondary gap-2 self-start focus-visible:outline-sky!">
              Get started
              <Icon name="arrowRight" size={18} className="arrow" />
            </button>
            <p className="text-[14px] text-white/75">Four short steps · review everything before you finish</p>
          </div>
        </div>
      </section>

      <ul className="mt-6 grid gap-4 md:grid-cols-3">
        {VALUES.map(({ title, body, icon, tint }) => (
          <li key={title} className={`${card} rounded-3xl p-6`}>
            <span aria-hidden="true" className={`inline-flex size-11 items-center justify-center rounded-xl text-navy ${tint}`}>
              <Icon name={icon} />
            </span>
            <h2 className="mt-4 text-[17px] font-semibold text-navy">{title}</h2>
            <p className="mt-1.5 text-[15px] leading-[1.55] text-ink">{body}</p>
          </li>
        ))}
      </ul>

      <section aria-labelledby="steps-heading" className={`${card} mt-6 p-6 sm:p-8`}>
        <h2 id="steps-heading" className="font-serif text-[24px] font-medium tracking-[-0.015em] text-navy">
          What you&apos;ll set up
        </h2>
        <ol className="mt-5 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          {STEPS.map(({ title, intro }, i) => (
            <li key={title} className="flex gap-3.5 lg:block">
              <span aria-hidden="true" className="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-sky-pale text-[15px] font-semibold text-navy">
                {i + 1}
              </span>
              <span className="block lg:mt-3">
                <span className="block text-[16px] font-semibold text-navy">{title}</span>
                <span className="mt-0.5 block text-[14px] leading-snug text-ink">{intro}</span>
              </span>
            </li>
          ))}
        </ol>
        <div className="mt-7 flex flex-col gap-4 border-t border-navy/8 pt-6 sm:flex-row sm:items-center sm:justify-between">
          <p className="text-[14px] leading-snug text-ink">You can go back and edit any step before you finish.</p>
          <button type="button" onClick={onStart} className="btn btn-primary gap-2 self-start sm:self-auto">
            Get started
            <Icon name="arrowRight" size={18} className="arrow" />
          </button>
        </div>
      </section>
    </div>
  );
}

function IntroArt() {
  return (
    <svg aria-hidden="true" viewBox="0 0 320 240" fill="none" className="pointer-events-none absolute -right-12 top-1/2 hidden h-[135%] -translate-y-1/2 lg:block">
      <circle cx="210" cy="120" r="110" stroke="var(--color-sky)" strokeOpacity="0.22" strokeWidth="2" />
      <circle cx="210" cy="120" r="74" stroke="var(--color-sky)" strokeOpacity="0.32" strokeWidth="2" />
      <circle cx="210" cy="120" r="38" fill="var(--color-mint)" fillOpacity="0.85" />
      <path d="M197 121l9 9 17-19" stroke="#fff" strokeWidth="5" strokeLinecap="round" strokeLinejoin="round" />
      <path d="M10 210 C 90 196, 120 150, 172 128" stroke="var(--color-sun)" strokeOpacity="0.75" strokeWidth="3" strokeLinecap="round" strokeDasharray="2 10" />
    </svg>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Progress

function Stepper({ step, reached, onSelect }: { step: number; reached: number; onSelect: (i: number) => void }) {
  return (
    <nav aria-label="Onboarding progress" className="mt-5">
      <div aria-hidden="true" className="h-1.5 overflow-hidden rounded-full bg-navy/8 sm:hidden">
        <div className="h-full rounded-full bg-navy transition-[width] duration-300 motion-reduce:transition-none" style={{ width: `${((step + 1) / STEPS.length) * 100}%` }} />
      </div>
      <ol className="hidden gap-2 sm:grid sm:grid-cols-4">
        {STEPS.map(({ title }, i) => {
          const current = i === step;
          const done = i < step || (i <= reached && i !== step);
          const reachable = i <= reached && !current;
          const content = (
            <>
              <span
                aria-hidden="true"
                className={`inline-flex size-8 shrink-0 items-center justify-center rounded-full text-[14px] font-semibold transition-colors ${
                  current ? "bg-navy text-white" : done ? "bg-mint-soft text-navy" : "bg-white text-ink ring-1 ring-navy/20"
                }`}
              >
                {done ? <Icon name="check" size={16} /> : i + 1}
              </span>
              <span className={`min-w-0 text-left text-[14px] leading-tight ${current ? "font-semibold text-navy" : "font-medium text-ink"}`}>
                {title}
                <span className="sr-only">{current ? " (current step)" : done ? " (visited)" : " (not started)"}</span>
              </span>
            </>
          );
          return (
            <li key={title} className={`relative rounded-2xl border-t-[3px] pt-3 ${current ? "border-navy" : done ? "border-mint" : "border-navy/10"}`}>
              {reachable ? (
                <button type="button" onClick={() => onSelect(i)} className="flex w-full items-center gap-2.5 rounded-xl! py-1 pr-2 hover:bg-navy/5">
                  {content}
                </button>
              ) : (
                <span aria-current={current ? "step" : undefined} className="flex items-center gap-2.5 py-1 pr-2">
                  {content}
                </span>
              )}
            </li>
          );
        })}
      </ol>
    </nav>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Step 1 — Professional profile

type StepProps = { draft: Draft; errors: StepErrors; update: (patch: Partial<Draft>) => void };

function ProfileStep({
  draft,
  errors,
  update,
  setPhoto,
  onPhotoError,
  firstName,
  lastName,
}: StepProps & { setPhoto: (url: string | null) => void; onPhotoError: (message: string) => void; firstName: string; lastName: string }) {
  return (
    <div className="grid gap-7">
      <div className="flex flex-col gap-4 rounded-2xl bg-canvas p-4 ring-1 ring-navy/8 sm:flex-row sm:items-center sm:justify-between">
        <div className="min-w-0">
          <p className="text-[12px] font-semibold uppercase tracking-[0.06em] text-ink">From your account</p>
          <p className="mt-1 text-[16px] font-semibold text-navy wrap-anywhere">
            {firstName} {lastName}
          </p>
          <p className="mt-0.5 text-[13px] leading-snug text-ink">Your Coach profile uses your account name. You can change it in My Profile.</p>
        </div>
        <Link href="/dashboard/profile" className="shrink-0 self-start rounded-full! px-3 py-2 text-[14px] font-semibold text-navy underline-offset-4 hover:underline sm:self-center">
          Go to My Profile
        </Link>
      </div>

      <div>
        <p className="text-[14px] font-semibold text-navy" id="co-photo-label">
          Profile photo (optional)
        </p>
        <div className="mt-3 flex items-center gap-5">
          <span className="inline-flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-full bg-sky-pale text-[24px] font-semibold text-navy ring-1 ring-navy/10">
            {draft.photoUrl ? (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={draft.photoUrl} alt="Your selected profile photo" className="size-full object-cover" />
            ) : (
              <span aria-hidden="true">{initials(firstName, lastName) || <Icon name="camera" />}</span>
            )}
          </span>
          <div className="flex flex-wrap items-center gap-2">
            <input
              id="co-photo"
              type="file"
              accept="image/*"
              aria-labelledby="co-photo-label co-photo-button"
              aria-describedby={`co-photo-hint${errors.photo ? " co-photo-error" : ""}`}
              className="peer sr-only"
              onChange={(e) => {
                const file = e.target.files?.[0];
                e.target.value = "";
                if (!file) return;
                if (!file.type.startsWith("image/")) return onPhotoError("Choose an image file, such as a JPG or PNG.");
                setPhoto(URL.createObjectURL(file));
              }}
            />
            <label
              id="co-photo-button"
              htmlFor="co-photo"
              className="btn btn-secondary cursor-pointer ring-1 ring-navy/15 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-navy"
            >
              <Icon name="camera" size={18} />
              {draft.photoUrl ? "Change photo" : "Choose photo"}
            </label>
            {draft.photoUrl && (
              <button type="button" onClick={() => setPhoto(null)} className="btn px-4 text-navy underline-offset-4 hover:underline">
                Remove
              </button>
            )}
          </div>
        </div>
        <p id="co-photo-hint" className="mt-2 text-[13px] leading-snug text-ink">
          A clear, friendly photo of your face works best. JPG or PNG.
        </p>
        {errors.photo && (
          <p id="co-photo-error" className="mt-2 text-[13px] font-medium text-error">
            <span className="sr-only">Error: </span>
            {errors.photo}
          </p>
        )}
      </div>

      <TextField
        id="co-headline"
        label="Professional headline"
        value={draft.headline}
        onChange={(headline) => update({ headline })}
        error={errors.headline}
        maxLength={LIMITS.headline + 20}
        count={LIMITS.headline}
        placeholder="e.g. Math coach helping high school students build confidence"
        hint="One line that sums up what you coach."
      />

      <TextField
        id="co-bio"
        label="Professional introduction"
        multiline
        rows={5}
        value={draft.bio}
        onChange={(bio) => update({ bio })}
        error={errors.bio}
        maxLength={LIMITS.bio + 100}
        count={LIMITS.bio}
        hint="Who you are, what you coach and how you like to teach."
      />

      <ChoiceGroup id="co-languages" legend="Languages you can coach in" hint="Choose all that apply." error={errors.languages}>
        {LANGUAGES.map((lang) => {
          const selected = draft.languages.includes(lang);
          return (
            <Chip
              key={lang}
              selected={selected}
              onToggle={() => update({ languages: selected ? draft.languages.filter((l) => l !== lang) : [...draft.languages, lang] })}
            >
              {lang}
            </Chip>
          );
        })}
      </ChoiceGroup>
    </div>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Step 2 — Expertise and skills

function ExpertiseStep({ draft, errors, update }: StepProps) {
  const has = (skill: string) => draft.skills.some((s) => s.toLocaleLowerCase() === skill.toLocaleLowerCase());
  const full = draft.skills.length >= LIMITS.skills;
  const suggestions = draft.categories.flatMap((c) => SUGGESTED_SKILLS[c] ?? []).filter((s, i, all) => all.indexOf(s) === i);

  const addSkill = (skill: string) => {
    if (has(skill) || full) return;
    update({ skills: [...draft.skills, skill] });
  };
  const removeSkill = (skill: string) => update({ skills: draft.skills.filter((s) => s !== skill) });

  return (
    <div className="grid gap-8">
      <fieldset
        id="co-categories"
        tabIndex={-1}
        aria-describedby={`co-categories-hint${errors.categories ? " co-categories-error" : ""}`}
        className="rounded-lg outline-offset-4"
      >
        <legend className="text-[14px] font-semibold text-navy">Learning areas</legend>
        <p id="co-categories-hint" className="mt-1 text-[13px] leading-snug text-ink">
          Choose one or more areas you&apos;d like to coach in.
        </p>
        <div className="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {AREAS.map(({ label, blurb, icon, tint }) => {
            const selected = draft.categories.includes(label);
            return (
              <button
                key={label}
                type="button"
                aria-pressed={selected}
                onClick={() => update({ categories: selected ? draft.categories.filter((c) => c !== label) : [...draft.categories, label] })}
                className={`relative flex items-start gap-3.5 rounded-2xl! p-4 text-left transition-[box-shadow,background-color] duration-150 ${
                  selected ? "bg-sky-pale/45 ring-2 ring-navy" : "bg-white ring-1 ring-navy/12 hover:bg-canvas hover:ring-navy/30"
                }`}
              >
                <span aria-hidden="true" className={`inline-flex size-10 shrink-0 items-center justify-center rounded-xl ${tint}`}>
                  <Icon name={icon} size={20} />
                </span>
                <span className="min-w-0 pr-6">
                  <span className="block text-[15px] font-semibold text-navy">{label}</span>
                  <span className="mt-0.5 block text-[13px] leading-snug text-ink">{blurb}</span>
                </span>
                <span
                  aria-hidden="true"
                  className={`absolute right-3 top-3 inline-flex size-6 items-center justify-center rounded-full transition-colors ${
                    selected ? "bg-navy text-white" : "ring-1 ring-navy/20"
                  }`}
                >
                  {selected && <Icon name="check" size={14} />}
                </span>
              </button>
            );
          })}
        </div>
        {errors.categories && (
          <p id="co-categories-error" className="mt-2 text-[13px] font-medium text-error">
            <span className="sr-only">Error: </span>
            {errors.categories}
          </p>
        )}
      </fieldset>

      <ChoiceGroup
        id="co-skills"
        legend="Suggested subjects and skills"
        hint={draft.categories.length ? "Select any that fit, or add your own below." : "Choose a learning area above to see suggestions."}
        error={errors.skills}
      >
        {suggestions.map((s) => (
          <Chip key={s} selected={has(s)} onToggle={() => (has(s) ? removeSkill(draft.skills.find((x) => x.toLocaleLowerCase() === s.toLocaleLowerCase())!) : addSkill(s))}>
            {s}
          </Chip>
        ))}
      </ChoiceGroup>

      <TagInput id="co-skill-input" label="Add your own subject or skill" onAdd={addSkill} disabled={full} maxLength={LIMITS.skill} />

      <div>
        <h2 className="flex items-baseline justify-between text-[14px] font-semibold text-navy">
          Your subjects and skills
          <span className="text-[13px] font-medium tabular-nums text-ink">
            {draft.skills.length}/{LIMITS.skills}
          </span>
        </h2>
        {draft.skills.length === 0 ? (
          <p className="mt-2 rounded-2xl border border-dashed border-navy/20 px-4 py-4 text-[14px] text-ink">
            Nothing added yet. Selected and added skills appear here.
          </p>
        ) : (
          <ul aria-label="Selected subjects and skills" className="mt-3 flex flex-wrap gap-2">
            {draft.skills.map((s) => (
              <li key={s} className="inline-flex min-h-10 items-center gap-1 rounded-full bg-navy pl-4 pr-1 text-[14px] font-medium text-white">
                {s}
                <button
                  type="button"
                  aria-label={`Remove ${s}`}
                  onClick={() => {
                    removeSkill(s);
                    document.getElementById("co-skill-input")?.focus();
                  }}
                  className="inline-flex size-8 items-center justify-center rounded-full! text-white/80 hover:bg-white/15 hover:text-white focus-visible:outline-sky!"
                >
                  <Icon name="close" size={16} />
                </button>
              </li>
            ))}
          </ul>
        )}
      </div>
    </div>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Step 3 — Experience and qualifications (all optional)

function ExperienceStep({ draft, errors, update }: StepProps) {
  const setLink = (i: number, value: string) => update({ links: draft.links.map((l, j) => (j === i ? value : l)) });

  return (
    <div className="grid gap-7">
      <p className="flex items-start gap-2.5 rounded-2xl bg-canvas px-4 py-3 text-[14px] leading-snug text-navy ring-1 ring-navy/8">
        <Icon name="info" size={18} className="mt-px shrink-0" />
        <span>
          Everything here is optional. Formal qualifications aren&apos;t needed to share every kind of skill. Please
          don&apos;t enter ID numbers, licence numbers or other personal documents.
        </span>
      </p>

      <TextField
        id="co-experience"
        label="Relevant experience (optional)"
        multiline
        rows={4}
        value={draft.experience}
        onChange={(experience) => update({ experience })}
        maxLength={LIMITS.experience + 50}
        count={LIMITS.experience}
        placeholder="e.g. Four years teaching Grade 10 math; weekend reading volunteer"
        hint="Teaching, coaching, mentoring or professional work related to what you coach."
      />

      <TextField
        id="co-education"
        label="Education (optional)"
        multiline
        rows={2}
        value={draft.education}
        onChange={(education) => update({ education })}
        maxLength={LIMITS.education + 50}
        count={LIMITS.education}
        placeholder="e.g. BS Mathematics"
      />

      <TextField
        id="co-certifications"
        label="Certifications and qualifications (optional)"
        multiline
        rows={3}
        value={draft.certifications}
        onChange={(certifications) => update({ certifications })}
        maxLength={LIMITS.certifications + 50}
        count={LIMITS.certifications}
        placeholder="e.g. TESOL certificate"
        hint="List names only. No documents are needed."
      />

      <fieldset aria-describedby={`co-links-hint${errors.links ? " co-links-error" : ""}`}>
        <legend className="text-[14px] font-semibold text-navy">Portfolio or professional links (optional)</legend>
        <p id="co-links-hint" className="mt-1 text-[13px] leading-snug text-ink">
          Up to {LIMITS.links} links, such as a portfolio, website or professional profile.
        </p>
        <ul className="mt-3 grid gap-2.5">
          {draft.links.map((link, i) => (
            <li key={i} className="flex items-center gap-2">
              <label htmlFor={`co-link-${i}`} className="sr-only">
                Link {i + 1}
              </label>
              <span className="relative min-w-0 flex-1">
                <Icon name="link" size={18} className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-ink" />
                <input
                  id={`co-link-${i}`}
                  type="url"
                  inputMode="url"
                  spellCheck={false}
                  value={link}
                  placeholder="https://"
                  onChange={(e) => setLink(i, e.target.value)}
                  aria-invalid={errors.links ? true : undefined}
                  className={`h-12 w-full rounded-full! border bg-white pl-11 pr-5 text-[15px] text-navy caret-navy outline-transparent! transition-[border-color,box-shadow] duration-150 placeholder:text-ink/80 ${
                    errors.links
                      ? "border-error focus:shadow-[inset_0_0_0_1px_var(--color-error)]"
                      : "border-navy/55 hover:border-navy/80 focus:border-navy focus:shadow-[inset_0_0_0_1px_var(--color-navy)]"
                  }`}
                />
              </span>
              {draft.links.length > 1 && (
                <button
                  type="button"
                  aria-label={`Remove link ${i + 1}`}
                  onClick={() => update({ links: draft.links.filter((_, j) => j !== i) })}
                  className="inline-flex size-11 shrink-0 items-center justify-center rounded-full! text-ink hover:bg-navy/5 hover:text-navy"
                >
                  <Icon name="close" size={18} />
                </button>
              )}
            </li>
          ))}
        </ul>
        {errors.links && (
          <p id="co-links-error" className="mt-2 text-[13px] font-medium text-error">
            <span className="sr-only">Error: </span>
            {errors.links}
          </p>
        )}
        {draft.links.length < LIMITS.links && (
          <button
            type="button"
            onClick={() => update({ links: [...draft.links, ""] })}
            className="mt-3 inline-flex items-center gap-1.5 rounded-full! px-2 py-1.5 text-[14px] font-semibold text-navy hover:bg-navy/5"
          >
            <Icon name="plus" size={18} />
            Add another link
          </button>
        )}
      </fieldset>
    </div>
  );
}

// ---------------------------------------------------------------------------------------------------------------
// Step 4 — Review

function ReviewStep({ draft, onEdit }: { draft: Draft; onEdit: (step: number) => void }) {
  const links = draft.links.map((l) => l.trim()).filter(Boolean);
  return (
    <div className="grid gap-5">
      <Summary title="Professional profile" onEdit={() => onEdit(0)}>
        <Row term="Photo" value={draft.photoUrl ? "Added" : ""} />
        <Row term="Headline" value={draft.headline} />
        <Row term="Introduction" value={draft.bio} clamp />
        <Row term="Languages" value={draft.languages.join(", ")} />
      </Summary>

      <Summary title="Expertise and skills" onEdit={() => onEdit(1)}>
        <Row term="Learning areas" value={draft.categories.join(", ")} />
        <Row term="Subjects and skills" value={draft.skills.join(", ")} />
      </Summary>

      <Summary title="Experience and qualifications" onEdit={() => onEdit(2)}>
        <Row term="Experience" value={draft.experience} clamp />
        <Row term="Education" value={draft.education} />
        <Row term="Certifications" value={draft.certifications} />
        <Row term="Links" value={links.join("\n")} />
      </Summary>
    </div>
  );
}

function Summary({ title, onEdit, children }: { title: string; onEdit: () => void; children: React.ReactNode }) {
  return (
    <section className="rounded-2xl p-5 ring-1 ring-navy/10">
      <div className="flex items-center justify-between gap-3">
        <h2 className="text-[16px] font-semibold text-navy">{title}</h2>
        <button
          type="button"
          onClick={onEdit}
          className="inline-flex items-center gap-1.5 rounded-full! px-3 py-1.5 text-[14px] font-semibold text-navy hover:bg-navy/5"
        >
          <Icon name="edit" size={16} />
          Edit<span className="sr-only"> {title.toLowerCase()}</span>
        </button>
      </div>
      <dl className="mt-3 grid gap-3">{children}</dl>
    </section>
  );
}

function Row({ term, value, clamp }: { term: string; value: string; clamp?: boolean }) {
  const v = value.trim();
  return (
    <div className="grid gap-0.5 sm:grid-cols-[160px_minmax(0,1fr)] sm:gap-4">
      <dt className="text-[13px] font-semibold text-ink">{term}</dt>
      <dd className={`whitespace-pre-line text-[14px] leading-[1.55] wrap-anywhere ${v ? "text-navy" : "italic text-ink"} ${clamp ? "line-clamp-3" : ""}`}>
        {v || "Not provided"}
      </dd>
    </div>
  );
}
