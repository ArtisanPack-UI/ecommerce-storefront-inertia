/**
 * @artisanpack-ui/ecommerce-storefront-core
 *
 * Shared code for the React and Vue ecommerce storefronts: prop types, page
 * names and the resolver convention, translations, money helpers, SEO head
 * tags, client hook names and the client registry contracts. The storefront's stylesheet is
 * `@artisanpack-ui/ecommerce-storefront-core/storefront.css`.
 *
 * @since 1.0.0
 */

export {
  ECOMMERCE_STOREFRONT_PAGE_PREFIX,
  EcommerceStorefrontPageNotFoundError,
  createPageResolver,
  isEcommerceStorefrontPage,
} from './pages';
export type { PageLoader, PageResolverOptions } from './pages';

export {
  TRANSLATIONS_ELEMENT_ID,
  __,
  choose,
  getLocale,
  loadPageTranslations,
  loadTranslations,
  makeReplacements,
  pluralIndex,
  setTranslations,
  trans_choice,
} from './i18n';
export type { Replacements } from './i18n';

export {
  InvalidAmountError,
  MINUS,
  PERCENT_SCALE,
  formatMoney,
  fromDecimal,
  subunit,
  toDecimal,
  toMajor,
  toMinor,
} from './money';

export {
  PAYMENT_FAILURE_MAX_LENGTH,
  createRedirectDriver,
  paymentFailureMessage,
} from './checkout';

export { jsonLdText, seoDocumentTitle, seoHeadTags } from './seo';
export type { SeoHeadTag } from './seo';

export { CLIENT_HOOK_PREFIX, HOOKS } from './hooks';
export type { EcommerceStorefrontHookName } from './hooks';

export { RegistryError, createClientRegistry, createRegistries } from './registry';
export type {
  ClientRegistry,
  EcommerceStorefrontRegistries,
  RegisterOptions,
  RegistryEntry,
} from './registry';

export * from './types';
