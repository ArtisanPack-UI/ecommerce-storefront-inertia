import { describe, expect, it } from 'vitest';
import { PAYMENT_FAILURE_MAX_LENGTH, createRedirectDriver, paymentFailureMessage } from '../src';
import type { PaymentDriverContext, RedirectPaymentDriverProps } from '../src';

const context = (redirectUrl: string | null): PaymentDriverContext<RedirectPaymentDriverProps> => ({
  payment: {
    gateway: 'hosted',
    label: 'Hosted pay',
    reference: 'ps_1',
    driver: 'redirect',
    component: 'redirect',
    props: { redirectUrl },
  },
  returnUrl: '/shop/checkout/return',
  stillPayable: async () => true,
});

describe('paymentFailureMessage', () => {
  it('shows a provider message as plain text', () => {
    expect(paymentFailureMessage('  Your <b>card</b>\n was declined. ')).toBe(
      'Your card was declined.',
    );
  });

  it('falls back to the generic message', () => {
    expect(paymentFailureMessage('<br>')).toBe(
      "Your payment couldn't be completed. Try again or use another payment method.",
    );
    expect(paymentFailureMessage(undefined)).toBe(
      "Your payment couldn't be completed. Try again or use another payment method.",
    );
  });

  it('keeps a long message short', () => {
    const message = paymentFailureMessage('x'.repeat(500));

    expect(message).toHaveLength(PAYMENT_FAILURE_MAX_LENGTH);
    expect(message.endsWith('…')).toBe(true);
  });
});

describe('createRedirectDriver', () => {
  it('leaves for the provider page', async () => {
    await expect(
      createRedirectDriver().confirm(context('https://pay.example.test/s/1')),
    ).resolves.toEqual({
      status: 'redirect',
      url: 'https://pay.example.test/s/1',
    });
  });

  it('refuses a missing or unsafe URL', async () => {
    for (const url of [null, 'javascript:alert(1)']) {
      await expect(createRedirectDriver().confirm(context(url))).resolves.toEqual({
        status: 'failed',
        message: "This payment method isn't available.",
      });
    }
  });
});
