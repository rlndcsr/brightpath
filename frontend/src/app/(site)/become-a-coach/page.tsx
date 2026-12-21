import type { Metadata } from "next";
import { BecomeCoachActions } from "@/components/coach/BecomeCoachActions";
import { PageHeader } from "@/components/Sky";

export const metadata: Metadata = { title: "Become a Coach" };

export default function BecomeATutor() {
  return (
    <>
      <PageHeader eyebrow="For Coaches" title={<>Teach with <em className="font-semibold">BrightPath</em></>}>
        Share your knowledge and skills with learners. Set up a professional profile, choose the subjects and skills you
        coach, and see how your Coach profile could look.
      </PageHeader>
      <div className="mx-auto flex w-full max-w-[1152px] justify-center px-6 py-16">
        <div className="pill-pair">
          <BecomeCoachActions />
        </div>
      </div>
    </>
  );
}
