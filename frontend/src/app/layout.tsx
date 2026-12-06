import type { Metadata } from "next";
import { Hanken_Grotesk, Newsreader } from "next/font/google";
import "./globals.css";

const newsreader = Newsreader({
  variable: "--font-newsreader",
  subsets: ["latin"],
  style: ["normal", "italic"],
  display: "swap",
});

const hanken = Hanken_Grotesk({
  variable: "--font-hanken",
  subsets: ["latin"],
  display: "swap",
});

export const metadata: Metadata = {
  title: { default: "BrightPath · Tutors across the Philippines", template: "%s · BrightPath" },
  description: "Find tutors for academics, languages, coding and test prep, online or near you in the Philippines.",
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html lang="en" className={`${newsreader.variable} ${hanken.variable} antialiased`}>
      {/* Page chrome lives in the route groups: (site) adds the header and footer, (auth) its own frame. */}
      <body className="flex min-h-svh flex-col font-sans">{children}</body>
    </html>
  );
}
