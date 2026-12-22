// Outline icons for the signed-in workspace: 24px grid, 1.75 stroke, currentColor. Decorative only (aria-hidden);
// every control that uses one carries its own text label.

const PATHS = {
  dashboard: "M4 4h6.5v6.5H4zM13.5 4H20v6.5h-6.5zM4 13.5h6.5V20H4zM13.5 13.5H20V20h-6.5z",
  profile: "M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4.5 20c1.4-3.4 4.2-5 7.5-5s6.1 1.6 7.5 5",
  discover: "M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM15.5 8.5l-2 5-5 2 2-5 5-2Z",
  bookings: "M8 3v3.5M16 3v3.5M4 9.5h16M5.5 5h13A1.5 1.5 0 0 1 20 6.5v12a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18.5v-12A1.5 1.5 0 0 1 5.5 5Z",
  coach: "M4 4.5h16v10.5H4zM12 15v4.5M8 20h8M8 9.5h5",
  settings: "M4 7h9M17 7h3M4 17h3M11 17h9M15 9a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM9 19a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z",
  messages: "M5.5 5h13A1.5 1.5 0 0 1 20 6.5v8a1.5 1.5 0 0 1-1.5 1.5H12l-4.5 3.5V16h-2A1.5 1.5 0 0 1 4 14.5v-8A1.5 1.5 0 0 1 5.5 5Z",
  notifications: "M6 16.5V11a6 6 0 1 1 12 0v5.5l1.5 1.5h-15L6 16.5ZM10 20.5a2 2 0 0 0 4 0",
  search: "M11 17.5a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13ZM20 20l-4.4-4.4",
  lock: "M7.5 10.5V8a4.5 4.5 0 0 1 9 0v2.5M6 10.5h12V20H6z",
  home: "M4 10.5 12 4l8 6.5V19a1 1 0 0 1-1 1h-4.5v-5.5h-5V20H5a1 1 0 0 1-1-1v-8.5Z",
  saved: "M7 4h10a1 1 0 0 1 1 1v15l-6-4-6 4V5a1 1 0 0 1 1-1Z",
  chevronLeft: "M14.5 6.5 9 12l5.5 5.5",
  arrowRight: "M5 12h14M13 6l6 6-6 6",
  filter: "M4 6.5h16M7 12h10M10 17.5h4",
  academics: "M12 6.5C10.5 5.2 8.3 4.5 4 4.5v13c4.3 0 6.5.7 8 2 1.5-1.3 3.7-2 8-2v-13c-4.3 0-6.5.7-8 2ZM12 6.5v13",
  technology: "M5 5.5h14V15H5zM3 18.5h18M10.5 8.25 8.5 10.25l2 2M13.5 8.25l2 2-2 2",
  languages: "M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM3.5 12h17M12 3c2.3 2.5 3.5 5.5 3.5 9s-1.2 6.5-3.5 9c-2.3-2.5-3.5-5.5-3.5-9S9.7 5.5 12 3Z",
  creative: "M4.5 19.5 5.5 15.5 16 5a2.1 2.1 0 0 1 3 3L8.5 18.5l-4 1ZM14 7l3 3",
  career: "M4 8h16v11H4zM9 8V5.5h6V8M4 13h16",
  gaming: "M7.5 7.5h9a4.5 4.5 0 0 1 4.4 5.4l-.8 4a2.3 2.3 0 0 1-4 1L14.5 16h-5l-1.6 1.9a2.3 2.3 0 0 1-4-1l-.8-4a4.5 4.5 0 0 1 4.4-5.4ZM8.5 10.5v3M7 12h3M15.5 11v.01M17.5 13v.01",
  grow: "M4 17l5.5-5.5 3.5 3.5L20 8M15 8h5v5",
  check: "M5 12.5l4.5 4.5L19 7",
  plus: "M12 5v14M5 12h14",
  close: "M7 7l10 10M17 7 7 17",
  menu: "M4 7h16M4 12h16M4 17h16",
  camera: "M4 8.5h3.2L8.8 6h6.4l1.6 2.5H20V19H4zM12 16a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z",
  link: "M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1",
  edit: "M4.5 19.5 5.5 15.5 16 5a2.1 2.1 0 0 1 3 3L8.5 18.5l-4 1ZM14 7l3 3",
  info: "M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM12 11v5.5M12 7.5v.01",
  clock: "M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM12 7.5V12l3 2",
  wallet: "M4.5 7.5h14a1.5 1.5 0 0 1 1.5 1.5v9a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18V6.5A1.5 1.5 0 0 1 5.5 5H17M16 14h.01",
  inbox: "M4 13.5 6.5 5h11l2.5 8.5V19H4zM4 13.5h4.5l1 2h5l1-2H20",
  services: "M4 8h16v11H4zM9 8V5.5h6V8M4 13h16",
  users: "M9 11.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM3 19.5c.9-3 3.2-4.5 6-4.5s5.1 1.5 6 4.5M16 4.8a3.5 3.5 0 0 1 0 6.4M18 15.3c1.4.6 2.4 2 3 4.2",
} as const;

export type IconName = keyof typeof PATHS;

export function Icon({ name, size = 22, className }: { name: IconName; size?: number; className?: string }) {
  return (
    <svg
      width={size}
      height={size}
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.75"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
      className={className}
    >
      <path d={PATHS[name]} />
    </svg>
  );
}
