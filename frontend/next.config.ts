import type { NextConfig } from "next";

// Build output directory (Feature 002 AG-2, option (c); research R17). The isolated browser-test launcher
// (backend/scripts/browser-test-backend.ps1) sets BRIGHTPATH_NEXT_DIST_DIR=.next-browser-test for its own process,
// so the ordinary `.next` build is never replaced. Any other value falls back to the default `.next`.
const distDir = process.env.BRIGHTPATH_NEXT_DIST_DIR === ".next-browser-test" ? ".next-browser-test" : ".next";

const nextConfig: NextConfig = {
  distDir,
  // Public routes renamed from "tutor" to "coach" terminology; keep old URLs working.
  // Temporary (307) while the prototype's URLs may still change; query strings pass through.
  async redirects() {
    return [
      { source: "/tutors", destination: "/coaches", permanent: false },
      { source: "/tutors/:id", destination: "/coaches/:id", permanent: false },
      { source: "/become-a-tutor", destination: "/become-a-coach", permanent: false },
    ];
  },
  /* config options here */
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
