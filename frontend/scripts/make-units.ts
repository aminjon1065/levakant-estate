// Выгрузка помещений для сервера: backend/database/data/units.json
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { buildUnits } from '../src/lib/units.ts';

const raw = JSON.parse(readFileSync(new URL('../src/data/levakant-data.json', import.meta.url), 'utf8'));
const units = buildUnits(raw);
const out = new URL('../../backend/database/data/units.json', import.meta.url);
mkdirSync(new URL('.', out), { recursive: true });
writeFileSync(out, JSON.stringify(units, null, 2) + '\n');
console.log(`units.json: ${units.length} помещений`);
