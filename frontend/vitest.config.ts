/// <reference types="vitest/config" />
import { getViteConfig } from 'astro/config';

// getViteConfig — чтобы тесты могли отрисовать компоненты .astro (astro/container).
export default getViteConfig({
  test: { globals: true, include: ['tests/site/**/*.test.ts', 'tests/astro/**/*.test.ts'] },
});
