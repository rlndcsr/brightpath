import type { Metadata } from "next";
import { Hanken_Grotesk, Newsreader } from "next/font/google";
import { AuthProvider } from "@/components/auth/AuthProvider";
import { RegistrationNoticeProvider } from "@/components/notices/RegistrationNoticeProvider";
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
  title: { default: "BrightPath · Learning and coaching across the Philippines", template: "%s · BrightPath" },
  description: "Find coaches for academics, languages, coding and test prep, online or near you in the Philippines.",
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html lang="en" className={`${newsreader.variable} ${hanken.variable} antialiased`}>
      {/* Page chrome lives in the route groups: (site) adds the header and footer, (auth) and
          (dashboard) their own frames. AuthProvider only mirrors the backend session (FR-070).
          RegistrationNoticeProvider holds the one-time, in-memory registration notice (Feature 003 TC-4). */}
      <body className="flex min-h-svh flex-col font-sans">
        <AuthProvider>
          <RegistrationNoticeProvider>{children}</RegistrationNoticeProvider>
        </AuthProvider>
      </body>
    </html>
  );
}
