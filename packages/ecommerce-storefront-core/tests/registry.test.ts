import { RegistryError, createClientRegistry, createRegistries } from '../src';

describe('createClientRegistry', () => {
  it('orders entries by position, then key, defaulting to 100', () => {
    const registry = createClientRegistry<string>();

    registry.register('digital', 'Digital', { position: 40 });
    registry.register('zeta', 'Zeta');
    registry.register('alpha', 'Alpha');
    registry.register('simple', 'Simple', { position: 10 });

    expect(registry.all().map((entry) => entry.key)).toEqual([
      'simple',
      'digital',
      'alpha',
      'zeta',
    ]);
    expect(registry.get('zeta')).toEqual({ key: 'zeta', component: 'Zeta', position: 100 });
  });

  it('replaces and removes entries by key', () => {
    const registry = createClientRegistry<string>();

    registry.register('orders', 'Old');
    registry.register('orders', 'New', { position: 5 });

    expect(registry.get('orders')?.component).toBe('New');

    registry.unregister('orders');

    expect(registry.has('orders')).toBe(false);
    expect(registry.get('orders')).toBeUndefined();
  });

  it('refuses an entry without a key or component', () => {
    const registry = createClientRegistry<string | null>();

    expect(() => registry.register(' ', 'X')).toThrow(RegistryError);
    expect(() => registry.register('x', null)).toThrow(RegistryError);
  });
});

describe('createRegistries', () => {
  it('hands out one empty registry per extension point', () => {
    const registries = createRegistries<string>();

    expect(Object.keys(registries)).toEqual([
      'productForms',
      'paymentDrivers',
      'headerActions',
      'productCardActions',
      'addToCartActions',
      'productSections',
      'cartSections',
      'checkoutSteps',
    ]);
    expect(registries.productForms.all()).toEqual([]);
    expect(registries.paymentDrivers.all()).toEqual([]);
  });
});
