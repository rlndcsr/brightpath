// Exact peso amounts as text (Feature 004 FR-014). No amount is ever converted to a number, so nothing is rounded.
// Messages and limits mirror backend/app/CoachServices/ServicePrice.php.

export type PriceCheck = { ok: true; value: string } | { ok: false; message: string };

/** Checks a typed price and returns it as a plain decimal string. Thousands separators ("1,200.50") are accepted. */
export function checkPrice(typed: string): PriceCheck {
  const text = typed.trim();
  const plain = /^\d{1,3}(,\d{3})+(\.\d+)?$/.test(text) ? text.replace(/,/g, "") : text;
  const match = /^(-?)(0|[1-9]\d*)(?:\.(\d+))?$/.exec(plain);
  if (!match) return { ok: false, message: "Enter the price as a number, for example 750 or 750.50." };
  const [, sign, pesos, decimals = ""] = match;
  if (decimals.length > 2) return { ok: false, message: "Use at most two decimal places." };
  const overMaximum = pesos.length > 6 || (pesos.length === 6 && (pesos !== "100000" || /[1-9]/.test(decimals)));
  if (sign || pesos === "0" || overMaximum) return { ok: false, message: "Enter a price from ₱1 to ₱100,000." };
  return { ok: true, value: plain };
}

/** "₱1,200" for "1200.00"; "₱1,200.50" for "1200.5". Expects a checked or saved decimal string. */
export function formatPeso(value: string): string {
  const [pesos, decimals = ""] = value.split(".");
  const cents = decimals.padEnd(2, "0");
  return `₱${pesos.replace(/\B(?=(\d{3})+$)/g, ",")}${cents === "00" ? "" : `.${cents}`}`;
}

/** The saved price as the Coach would type it: "750" for "750.00". */
export const editablePrice = (value: string) => value.replace(/\.00$/, "");
