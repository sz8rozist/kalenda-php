// Beágyazott (iframe-es) foglalási widget: a vállalkozó saját weboldalán jelenik meg a /embed/:slug címen.

/** A widget a gazda-oldal keretében fut-e. */
export function isEmbedded(): boolean {
  return window.location.pathname.startsWith('/embed/')
}

/** A beágyazó oldal eredete (a fizetés utáni "vissza az oldalra" linkhez); a böngésző referrerjéből, ha van. */
export function embedHost(): string | null {
  if (!isEmbedded()) return null
  try {
    return document.referrer ? new URL(document.referrer).origin : null
  } catch {
    return null
  }
}

/** A foglalási oldal alapútvonala: beágyazva /embed, különben /booking. */
export function bookingBase(): string {
  return isEmbedded() ? '/embed' : '/booking'
}
