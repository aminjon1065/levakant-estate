import { experimental_AstroContainer as AstroContainer } from 'astro/container';
import Header from '../../src/components/Header.astro';
import BottomBar from '../../src/components/BottomBar.astro';

const waTexts = (html: string) =>
  [...html.matchAll(/href="(https:\/\/wa\.me\/[^"]+)"/g)].map((m) => new URL(m[1].replaceAll('&amp;', '&')).searchParams.get('text'));

it('header and bottom bar default to the flat text and take the page text', async () => {
  const c = await AstroContainer.create();
  expect(waTexts(await c.renderToString(Header))).toEqual(['Здравствуйте! Интересует квартира в Retan Plaza.']);
  expect(waTexts(await c.renderToString(BottomBar))).toEqual(['Здравствуйте! Интересует квартира в Retan Plaza.']);
  const text = 'Здравствуйте! Интересует коммерческое помещение в Retan Plaza.';
  expect(waTexts(await c.renderToString(Header, { props: { waText: text } }))).toEqual([text]);
  expect(waTexts(await c.renderToString(BottomBar, { props: { waText: text } }))).toEqual([text]);
});
