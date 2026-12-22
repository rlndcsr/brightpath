/**
 * Coach service creation PRESENTATION PROTOTYPE (fictional data). With the gate (development server plus
 * BRIGHTPATH_MARKETPLACE_PROTOTYPE=1) this layout holds the in-memory sample services for every page below it, so
 * a created service shows in My Services; leaving these pages or refreshing resets it. Without the gate it adds
 * nothing and each page renders the 404 page; production builds drop the prototype entirely.
 */
export default async function CoachServicesLayout({ children }: { children: React.ReactNode }) {
  if (process.env.NODE_ENV === "development" && process.env.BRIGHTPATH_MARKETPLACE_PROTOTYPE === "1") {
    const { ServicesPrototypeProvider } = await import("@/prototype/marketplace/ServicesStore");
    return <ServicesPrototypeProvider>{children}</ServicesPrototypeProvider>;
  }
  return children;
}
