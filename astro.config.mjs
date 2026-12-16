import { defineConfig } from 'astro/config';

// Статическая сборка: каждая страница — готовый HTML, интерактив подгружается небольшими скриптами.
export default defineConfig({
  output: 'static',
  trailingSlash: 'always',
  // assets вместо _astro: имена с «_» не везде разрешены на хостингах и в превью
  build: { format: 'directory', assets: 'assets' },
  devToolbar: { enabled: false },
});
