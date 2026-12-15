/** Rebuild the Americas subset from a released Unicode CLDR dataset. No runtime dependency. */
import { writeFile } from 'node:fs/promises';
const version = process.argv[2] || '48.0.0';
if (!/^\d+\.\d+\.\d+$/.test(version)) throw new Error('Pass a released CLDR version, e.g. 48.0.0');
const source = `https://raw.githubusercontent.com/unicode-org/cldr-json/${version}/cldr-json/cldr-core/supplemental/territoryContainment.json`;
const response = await fetch(source, { signal: AbortSignal.timeout(15000) });
if (!response.ok) throw new Error(`CLDR HTTP ${response.status}`);
const data = await response.json(), groups = data.supplemental.territoryContainment, subset = {};
function visit(region) {
  if (subset[region]) return;
  if (!groups[region]?._contains?.length) throw new Error(`Missing CLDR region ${region}`);
  subset[region] = { _contains: groups[region]._contains };
  for (const child of groups[region]._contains) if (/^\d+$/.test(child)) visit(child);
}
visit('019');
const out = { source, note: 'Generated geographic descendants of UN M.49 Americas (019). Do not edit by hand.', supplemental: { version: data.supplemental.version, territoryContainment: subset } };
await writeFile(new URL('../wp-content/plugins/geolander-core/data/territory-containment.json', import.meta.url), JSON.stringify(out, null, 2) + '\n');
console.log(`Updated currency territories from CLDR ${version}; run currency tests before committing.`);
