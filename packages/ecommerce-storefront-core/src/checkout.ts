/**
 * Checkout helpers shared by the React and Vue payment drivers.
 *
 * @since 1.0.0
 */

import { __ } from './i18n';
import type { PaymentDriver, RedirectPaymentDriverProps } from './types/checkout';

/**
 * The longest failure message a driver shows, in characters.
 *
 * @since 1.0.0
 */
export const PAYMENT_FAILURE_MAX_LENGTH = 300;

/**
 * A provider's failure message as plain text the checkout can show: tags
 * removed, whitespace collapsed, at most {@link PAYMENT_FAILURE_MAX_LENGTH}
 * characters, and the generic message when nothing is left.
 *
 * @since 1.0.0
 *
 * @param message - What the provider said.
 */
export function paymentFailureMessage(message: unknown): string {
  const text =
    typeof message === 'string'
      ? message
          .replace(/<[^>]*>/g, '')
          .replace(/\s+/g, ' ')
          .trim()
      : '';

  if (text === '') {
    return __("Your payment couldn't be completed. Try again or use another payment method.");
  }

  return text.length > PAYMENT_FAILURE_MAX_LENGTH
    ? `${text.slice(0, PAYMENT_FAILURE_MAX_LENGTH - 1)}…`
    : text;
}

/**
 * The core `redirect` driver's behaviour: paying leaves for the provider's
 * page, which comes back to the checkout's return route. The server only
 * sends an http(s) URL; anything else says the method isn't available.
 *
 * @since 1.0.0
 */
export function createRedirectDriver(): PaymentDriver<RedirectPaymentDriverProps> {
  return {
    mount: () => undefined,
    confirm: async ({ payment }) => {
      const url = payment.props.redirectUrl;

      return typeof url === 'string' && /^https?:\/\//i.test(url)
        ? { status: 'redirect', url }
        : { status: 'failed', message: __("This payment method isn't available.") };
    },
  };
}
