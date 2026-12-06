import Image from "next/image";
import { Cloud } from "../Sky";

// Visual panel beside the Sign Up / Sign In forms (spec FR-027, FR-030). It reuses the hero's
// sky world: gradient, grain, clouds and arches, with the BrightPath owl instead of photography.
// The callout card sits in a notch cut from the panel's top-right corner, as in the reference.
// The two corner pieces are paper-coloured radial gradients that round the panel's edges into
// the notch.
const NOTCH_RADIUS = "28px";
const cornerStyle = {
  width: NOTCH_RADIUS,
  height: NOTCH_RADIUS,
  background: `radial-gradient(circle at 0 100%, transparent ${NOTCH_RADIUS}, var(--color-paper) calc(${NOTCH_RADIUS} + 0.5px))`,
};

export function BrandPanel() {
  return (
    <div className="sky grain relative h-full min-h-[560px] overflow-hidden rounded-[36px]">
      <div aria-hidden="true">
        <Cloud className="-left-28 top-[30%] w-[400px] opacity-90" />
        <Cloud className="-right-32 top-[52%] w-[420px] opacity-75" />
        <Cloud className="left-[14%] top-[13%] w-[220px] opacity-70" />
        <div className="absolute -left-16 bottom-0 h-[30%] w-[38%] rounded-t-full bg-[#cfe8f8]" />
        <div className="absolute -right-16 bottom-0 h-[24%] w-[34%] rounded-t-full bg-[#c6dbf2]" />
        {/* Tinted like the hero's portrait arches, so the owl sits on BrightPath colour, not a white blank. */}
        <div className="absolute bottom-0 left-1/2 h-[46%] w-[54%] max-w-[380px] -translate-x-1/2 rounded-t-full bg-lavender-soft/70" />
        <Image
          src="/images/brightpath-logo.svg"
          alt=""
          width={512}
          height={512}
          // Above the fold and the page's LCP from 1024px; same file as the header logo, so no extra download.
          loading="eager"
          className="absolute bottom-[4%] left-1/2 w-[46%] max-w-[330px] -translate-x-1/2 drop-shadow-[0_18px_28px_rgb(27_37_80/0.16)]"
        />
      </div>

      <div className="absolute right-0 top-0 w-[min(372px,68%)] rounded-bl-[28px] bg-paper pb-3.5 pl-3.5">
        <span aria-hidden="true" className="absolute right-full top-0" style={cornerStyle} />
        <span aria-hidden="true" className="absolute right-0 top-full" style={cornerStyle} />
        <div className="rounded-[24px] bg-white p-6 shadow-[0_1px_2px_rgb(27_37_80/0.06),0_10px_30px_rgb(27_37_80/0.07)] ring-1 ring-navy/8">
          <h2 className="font-serif text-[27px] font-medium leading-[1.1] tracking-[-0.02em] text-navy">
            Learn without <em className="font-bold">limits</em>
          </h2>
          <p className="mt-2.5 text-pretty text-[15px] leading-[1.55] text-ink">
            Find Coaches for academics, languages, coding and more, online or near you in the Philippines.
          </p>
        </div>
      </div>
    </div>
  );
}
