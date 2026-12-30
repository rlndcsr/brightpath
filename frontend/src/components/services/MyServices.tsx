"use client";

import { useEffect, useRef, useState } from "react";
import { CoachGate } from "@/components/coach/CoachGate";
import { Icon } from "@/components/dashboard/icons";
import { GuardedLink } from "@/components/navigation/NavigationBlocker";
import { ApiError, servicesApi, type CoachStatus, type ServiceFilter, type ServiceListData, type ServiceListItem } from "@/lib/api";
import { learningAreaLabel } from "@/lib/coach/catalog";
import { formatLabel, formatMinutes, NOT_DISCOVERABLE, STATUS_LABEL } from "@/lib/services/catalog";
import { formatPeso } from "@/lib/services/price";
import { ActionMessage, areaIcon, Availability, CoachLimitNotice, pageHeading, RestrictionNotice, StatusTag, type Message } from "./ServiceNotices";
import { useServiceActions, type ServiceAction } from "./useServiceActions";
import { useAccessCheck } from "./useServiceData";

/**
 * `/coach/services`: the Coach's own saved services (FR-048 to FR-052, FR-057). The backend searches, filters, orders,
 * counts and pages. Status counts cover every saved service; the number of matches is shown separately. No number is
 * shown while loading or after a failure.
 */
export function MyServicesPage() {
  return <CoachGate page="services">{(coach) => <MyServices coach={coach} />}</CoachGate>;
}

const FILTERS: { key: ServiceFilter; label: string }[] = [
  { key: "all", label: "All" },
  { key: "draft", label: STATUS_LABEL.draft },
  { key: "published", label: STATUS_LABEL.published },
  { key: "unpublished", label: STATUS_LABEL.unpublished },
  { key: "archived", label: STATUS_LABEL.archived },
];

type Query = { status: ServiceFilter; search: string; page: number };
type Result = { key: string; list: ServiceListData | null };

function MyServices({ coach }: { coach: CoachStatus }) {
  const [query, setQuery] = useState<Query>({ status: "all", search: "", page: 1 });
  const [typed, setTyped] = useState("");
  const [attempt, setAttempt] = useState(0);
  const [result, setResult] = useState<Result | null>(null);
  const [message, setMessage] = useState<Message | null>(null);
  const checkAccess = useAccessCheck();
  const access = useRef(checkAccess);
  const heading = useRef<HTMLHeadingElement>(null);
  useEffect(() => {
    access.current = checkAccess;
  });

  // Anything that belongs to another query or attempt counts as loading, so an old result or number never shows.
  const key = JSON.stringify([query, attempt, coach.state]);
  const current = result?.key === key ? result : null;
  const list = current?.list ?? null;
  const failed = current !== null && list === null;

  useEffect(() => {
    let active = true;
    servicesApi.list(query).then(
      (response) => active && setResult({ key, list: response }),
      (error: unknown) => {
        if (!active) return;
        if (error instanceof ApiError && [401, 403, 404].includes(error.status)) void access.current();
        setResult({ key, list: null });
      },
    );
    return () => {
      active = false;
    };
  }, [query, key]);

  // Searching waits for a pause in typing.
  useEffect(() => {
    const search = typed.trim();
    if (search === query.search) return;
    const timer = setTimeout(() => setQuery((q) => ({ ...q, search, page: 1 })), 300);
    return () => clearTimeout(timer);
  }, [typed, query.search]);

  const reload = () => setAttempt((n) => n + 1);
  const { ask, dialog } = useServiceActions({
    onDone: (text) => {
      setMessage({ text, tone: "success" });
      reload();
    },
    onProblem: (text, outdated) => {
      setMessage({ text, tone: "error" });
      if (outdated) reload();
    },
  });

  function clearSearch() {
    setTyped("");
    setQuery((q) => ({ ...q, search: "", page: 1 }));
    document.getElementById("service-search")?.focus();
  }

  function goTo(page: number) {
    setQuery((q) => ({ ...q, page }));
    window.scrollTo({ top: 0 });
    heading.current?.focus();
  }

  const canCreate = coach.capabilities.manage_services;
  const counts = list?.meta.counts;
  const none = !!counts && counts.all === 0 && counts.archived === 0;

  return (
    <div className="w-full pb-16 pt-6 sm:pt-8">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div className="max-w-[620px]">
          <h1 ref={heading} tabIndex={-1} className={pageHeading}>
            My Services
          </h1>
          <p className="mt-2 text-pretty text-[15.5px] leading-[1.55] text-ink">
            The one-on-one sessions you offer: what you teach, how a session runs and your price. {NOT_DISCOVERABLE}
          </p>
        </div>
        {canCreate && !none && <CreateLink className="shrink-0" />}
      </div>

      <ActionMessage message={message} className="mt-5" />
      <CoachLimitNotice coach={coach} className="mt-5" />

      {none ? (
        <section aria-labelledby="no-services-heading" className="surface mt-6 flex flex-col items-center px-6 py-12 text-center">
          <span className="inline-flex size-12 items-center justify-center rounded-full bg-sky-pale text-navy">
            <Icon name="services" size={24} />
          </span>
          <h2 id="no-services-heading" className="mt-4 font-serif text-[24px] font-medium tracking-[-0.02em] text-navy">
            No services yet
          </h2>
          <p className="mt-2 max-w-[440px] text-pretty text-[15px] leading-[1.6] text-ink">
            {canCreate
              ? "Describe what you teach, how a session runs and your price. You can save a draft with just a title and finish it later."
              : "You haven't saved any services."}
          </p>
          {canCreate && <CreateLink className="mt-6" label="Create your first service" />}
        </section>
      ) : (
        <>
          <div className="mt-6 flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div role="group" aria-label="Filter by status" className="flex flex-wrap gap-2">
              {FILTERS.map(({ key: status, label }) => {
                const selected = query.status === status;
                return (
                  <button
                    key={status}
                    type="button"
                    aria-pressed={selected}
                    onClick={() => setQuery((q) => ({ ...q, status, page: 1 }))}
                    className={`min-h-10 rounded-full px-4 text-[14px] font-medium transition-colors duration-150 motion-reduce:transition-none ${
                      selected ? "bg-navy text-white ring-1 ring-navy forced-colors:border-2" : "bg-white text-navy ring-1 ring-navy/20 hover:bg-sky-pale hover:ring-navy/40"
                    }`}
                  >
                    {label}
                    {counts && <span className="tabular-nums"> ({counts[status]})</span>}
                  </button>
                );
              })}
            </div>
            <form role="search" onSubmit={(e) => e.preventDefault()} className="relative w-full lg:max-w-[320px]">
              <label htmlFor="service-search" className="sr-only">
                Search your services by title
              </label>
              <Icon name="search" size={18} className="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-navy/55" />
              <input
                id="service-search"
                type="search"
                value={typed}
                maxLength={80}
                autoComplete="off"
                placeholder="Search by title"
                onChange={(e) => setTyped(e.target.value)}
                className="field h-11 pl-10 pr-3.5"
              />
            </form>
          </div>

          <p role="status" className="mt-4 min-h-5 text-[14px] text-ink">
            {list ? matches(list.meta.total, query) : failed ? "" : "Loading your services…"}
          </p>

          {failed ? (
            <div className="surface mt-3 p-8 text-center">
              <p role="alert" className="text-[16px] leading-[1.55] text-navy">
                We couldn&apos;t load your services. Check your connection and try again.
              </p>
              <button type="button" onClick={reload} className="btn btn-primary mt-6">
                Try again
              </button>
            </div>
          ) : !list ? (
            <div aria-hidden="true" className="mt-3 grid animate-pulse gap-4 motion-reduce:animate-none sm:grid-cols-2 xl:grid-cols-3">
              {[0, 1, 2].map((i) => (
                <div key={i} className="surface h-56" />
              ))}
            </div>
          ) : list.data.length === 0 ? (
            <section aria-label="No results" className="surface mt-3 px-6 py-10 text-center">
              <p className="text-[16px] font-semibold text-navy wrap-anywhere">
                {query.search ? `No service title matches “${query.search}”` : "No services with this status"}
              </p>
              <p className="mt-1.5 text-[14.5px] text-ink">
                {query.search ? "Check the spelling, or search in another status." : "Choose another status to see your other services."}
              </p>
              {query.search && (
                <button type="button" onClick={clearSearch} className="btn btn-secondary mt-5">
                  Clear search
                </button>
              )}
            </section>
          ) : (
            <ul aria-label="Services" className="mt-3 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
              {list.data.map((service) => (
                <ServiceCard key={service.id} service={service} ask={ask} />
              ))}
            </ul>
          )}

          {list && list.meta.last_page > 1 && (
            <nav aria-label="Pages" className="mt-8 flex items-center justify-center gap-4">
              <button type="button" disabled={list.meta.page <= 1} onClick={() => goTo(list.meta.page - 1)} className="btn btn-secondary btn-sm">
                Previous
              </button>
              <p className="text-[14px] tabular-nums text-ink">
                Page {list.meta.page} of {list.meta.last_page}
              </p>
              <button type="button" disabled={list.meta.page >= list.meta.last_page} onClick={() => goTo(list.meta.page + 1)} className="btn btn-secondary btn-sm">
                Next
              </button>
            </nav>
          )}
        </>
      )}
      {dialog}
    </div>
  );
}

function matches(total: number, { status, search }: Query): string {
  const noun = `${total} ${total === 1 ? "service" : "services"}`;
  const where = status === "all" ? "" : ` in ${STATUS_LABEL[status]}`;
  return search ? `${noun}${where} matching “${search}”` : `${noun}${where}`;
}

function CreateLink({ className = "", label = "Create Service" }: { className?: string; label?: string }) {
  return (
    <GuardedLink href="/coach/services/new" className={`btn btn-primary ${className}`}>
      <Icon name="plus" size={18} />
      {label}
    </GuardedLink>
  );
}

function ServiceCard({ service, ask }: { service: ServiceListItem; ask: (action: ServiceAction, service: ServiceListItem) => void }) {
  const { fields: f, actions } = service;
  const facts = [f.duration_minutes ? formatMinutes(f.duration_minutes) : "", formatLabel(f.delivery_format)].filter(Boolean);
  const name = <span className="sr-only"> {f.title}</span>;

  return (
    <li className="surface flex flex-col p-5">
      <div className="flex items-center justify-between gap-3">
        <p className="flex min-w-0 items-center gap-2 text-[13.5px] font-medium text-ink">
          {f.learning_area && <Icon name={areaIcon(f.learning_area)} size={17} className="shrink-0 text-navy/60" />}
          <span className="truncate">{f.learning_area ? learningAreaLabel(f.learning_area) : "No learning area yet"}</span>
        </p>
        <StatusTag status={service.status} />
      </div>
      <h2 className="mt-3 line-clamp-2 text-[17px] font-semibold leading-snug text-navy wrap-anywhere">{f.title}</h2>
      <p className="mt-1.5 text-[14px] text-ink">{facts.length > 0 ? facts.join(" · ") : "Session details not set"}</p>
      <p className="mt-3 text-[14px] text-ink">
        {f.price ? (
          <>
            <span className="font-serif text-[22px] font-medium tracking-[-0.02em] text-navy">{formatPeso(f.price)}</span> per session
          </>
        ) : (
          "Price not set"
        )}
      </p>
      <div className="mt-3 space-y-3 pb-5">
        <RestrictionNotice restriction={service.restriction} />
        <Availability service={service} />
      </div>
      <div className="-mx-1 mt-auto flex flex-wrap gap-2 border-t border-navy/8 px-1 pt-4">
        {actions.edit && (
          <GuardedLink href={`/coach/services/${service.id}/edit`} className="btn btn-secondary btn-sm">
            <Icon name="edit" size={16} />
            Edit{name}
          </GuardedLink>
        )}
        <GuardedLink href={`/coach/services/${service.id}`} className="btn btn-ghost btn-sm">
          Preview{name}
        </GuardedLink>
        {actions.publish && service.issues.length === 0 && (
          <button type="button" onClick={() => ask("publish", service)} className="btn btn-ghost btn-sm">
            {service.status === "unpublished" ? "Republish" : "Publish"}
            {name}
          </button>
        )}
        {actions.unpublish && (
          <button type="button" onClick={() => ask("unpublish", service)} className="btn btn-ghost btn-sm">
            Unpublish{name}
          </button>
        )}
        {actions.archive && (
          <button type="button" onClick={() => ask("archive", service)} className="btn btn-ghost btn-sm">
            Archive{name}
          </button>
        )}
      </div>
    </li>
  );
}
