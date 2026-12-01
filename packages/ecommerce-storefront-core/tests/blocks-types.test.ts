import { describe, expect, it } from 'vitest';
import type {
  StorefrontBlockPresentation,
  StorefrontBlockPropsResponse,
  StorefrontCheckoutStepsBlockProps,
  StorefrontTemplate,
} from '../src';

/*
 * Type-level fixtures in the shapes the server's block presenters send
 * (`tsc` checks them through `npm run type-check`), plus runtime checks
 * that a template's blocks key their props by client id.
 */

const steps: StorefrontCheckoutStepsBlockProps = {
  layout: 'multi_step',
  layoutOverride: null,
  steps: [
    { key: 'contact', label: 'Contact' },
    { key: 'payment', label: 'Payment' },
  ],
};

const price: StorefrontBlockPresentation<'artisanpack-commerce/product-price'> = {
  name: 'artisanpack-commerce/product-price',
  attributes: { productId: 0 },
  sample: false,
  interactive: false,
  props: {
    size: 'lg',
    price: {
      kind: 'regular',
      amount: '$10.00',
      was: null,
      min: null,
      max: null,
      onSale: false,
      percentOff: null,
      taxNote: null,
      currency: 'USD',
    },
  },
};

const template: StorefrontTemplate = {
  slug: 'single-product',
  theme: 'acme',
  blocks: [
    {
      name: 'core/group',
      attributes: {},
      innerBlocks: [
        { clientId: 'ec-block-1', name: 'artisanpack-commerce/product-price', attributes: {} },
      ],
    },
  ],
  blockProps: { 'ec-block-1': price, 'ec-block-2': null },
};

const response: StorefrontBlockPropsResponse = {
  block: {
    name: 'artisanpack-commerce/checkout-steps',
    attributes: { layout: 'store' },
    sample: false,
    interactive: true,
    props: steps,
  },
};

describe('commerce block types', () => {
  it('keys a template block to its props by client id', () => {
    const block = template.blocks[0]?.innerBlocks?.[0];

    expect(block?.clientId).toBe('ec-block-1');
    expect(template.blockProps[block?.clientId ?? '']?.name).toBe(block?.name);
    expect(template.blockProps['ec-block-2']).toBeNull();
  });

  it('carries a block presentation in the JSON route answer', () => {
    expect(response.block?.interactive).toBe(true);
    expect(steps.steps.map((step) => step.key)).toEqual(['contact', 'payment']);
  });
});
