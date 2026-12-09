import type { NextConfig } from "next";

const nextConfig: NextConfig = {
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
