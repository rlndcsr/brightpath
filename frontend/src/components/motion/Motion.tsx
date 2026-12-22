"use client";

import { inView, stagger, useAnimate, useReducedMotion, useScroll, useTransform, motion } from "motion/react";
import { useLayoutEffect } from "react";

/**
 * Shared motion utilities (DESIGN.md §14). Small client boundaries: server-rendered content is passed in as
 * `children`, so pages stay Server Components. Every effect here is decorative or an entrance; content is complete,
 * visible and usable without JavaScript and under `prefers-reduced-motion`.
 */

/** Entrance settle: decelerates without overshoot (DESIGN.md §14). */
export const EASE_ENTER = [0.22, 1, 0.36, 1] as const;

/**
 * Scroll-linked depth for DECORATIVE layers only (never text or controls). `speed` is the fraction of the page scroll
 * the layer lags by: 0.1 moves it 10px down for every 100px scrolled, so it appears further away. The transform is
 * driven by a motion value, with no React state update per scroll event. Reduced motion: the layer stays put.
 */
export function Parallax({ speed, className = "", children }: { speed: number; className?: string; children: React.ReactNode }) {
  const reduce = useReducedMotion();
  const { scrollY } = useScroll();
  // Clamped to the first screen: the layers sit in the hero, so nothing moves once the hero has scrolled away.
  const y = useTransform(scrollY, [0, 900], [0, 900 * speed]);
  return (
    <motion.div aria-hidden="true" className={`pointer-events-none absolute inset-0 ${className}`} style={reduce ? undefined : { y }}>
      {children}
    </motion.div>
  );
}

/**
 * A list whose items arrive once, in order (opacity and a short rise, 60ms apart), the first time the list scrolls
 * into view. Server-rendered items stay visible until hydration; only a list that is below the fold at that moment
 * is hidden (invisible to the reader) and then revealed, so nothing flashes and nothing stays hidden if scripts fail.
 * With `playIfVisible`, a list already on screen at mount plays the same entrance (client-rendered screens only,
 * where the list has not been painted yet). Reduced motion: no entrance at all.
 */
export function RevealList({
  className,
  children,
  playIfVisible = false,
  enabled = true,
  revealContents = false,
  delay = 0,
  as: Tag = "ul",
}: {
  className?: string;
  children: React.ReactNode;
  playIfVisible?: boolean;
  /** False renders the list at rest (for example on a return visit). */
  enabled?: boolean;
  /** Move each item's first child instead of the item, so a cell's own background (a tiled grid) never moves. */
  revealContents?: boolean;
  delay?: number;
  as?: "ul" | "ol";
}) {
  const [scope, animate] = useAnimate<HTMLUListElement & HTMLOListElement>();

  // Read once at mount (not a reactive hook value): a later re-run could hide and replay a list already shown.
  useLayoutEffect(() => {
    const list = scope.current;
    if (!list || !enabled || window.matchMedia("(prefers-reduced-motion: reduce)").matches) return;
    const items = Array.from(list.children, (item) => (revealContents ? item.firstElementChild : item)).filter(
      (item): item is HTMLElement => item instanceof HTMLElement,
    );
    const onScreen = list.getBoundingClientRect().top < window.innerHeight;
    if (onScreen && !playIfVisible) return;

    // Hidden synchronously, before this frame paints; the reveal then names its start values explicitly, because an
    // animation created in the same tick would otherwise read the not-yet-hidden values and finish at once.
    for (const item of items) {
      item.style.opacity = "0";
      item.style.transform = "translateY(14px)";
    }
    // The start delay belongs to a page entrance; a list revealed by scrolling starts at once.
    const reveal = (startDelay: number) => {
      animate(items, { opacity: [0, 1], y: [14, 0] }, { duration: 0.45, ease: EASE_ENTER, delay: stagger(0.06, { startDelay }) });
    };
    if (onScreen) {
      reveal(delay);
      return;
    }
    // Once, when a fifth of the list is visible; keyboard focus scrolls an item into view, which also reveals it.
    const stop = inView(
      list,
      () => {
        reveal(0);
        stop();
      },
      { amount: 0.2 },
    );
    return stop;
  }, [animate, scope, playIfVisible, enabled, revealContents, delay]);

  return (
    <Tag ref={scope} className={className}>
      {children}
    </Tag>
  );
}
