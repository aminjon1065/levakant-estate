// Пешеход для 3D-сцены: Cesium Man (© Cesium, CC BY 4.0) без текстуры с логотипом, упрощённая сетка, скелет и анимация шага.
// Запуск: node scripts/make-walker.mjs assets-src/CesiumMan.glb public/3d/walker.json   (нужны @gltf-transform/* и meshoptimizer)
// На выходе — тот же формат, что у модели дома: JSON с полем glb (GLB, сжатый gzip, в base64).
import { NodeIO } from '@gltf-transform/core';
import { ALL_EXTENSIONS } from '@gltf-transform/extensions';
import { weld, simplify, prune, dedup, quantize } from '@gltf-transform/functions';
import { MeshoptSimplifier } from 'meshoptimizer';
import { gzipSync } from 'node:zlib';
import { writeFileSync } from 'node:fs';
const [src, out] = process.argv.slice(2);
const io = new NodeIO().registerExtensions(ALL_EXTENSIONS);
const doc = await io.read(src); const root = doc.getRoot();
for (const m of root.listMaterials()) { m.setBaseColorTexture(null).setNormalTexture(null).setOcclusionTexture(null).setEmissiveTexture(null).setMetallicRoughnessTexture(null).setBaseColorFactor([1, 1, 1, 1]); }
for (const mesh of root.listMeshes()) for (const p of mesh.listPrimitives()) { const uv = p.getAttribute('TEXCOORD_0'); if (uv) p.setAttribute('TEXCOORD_0', null); }
await MeshoptSimplifier.ready;
await doc.transform(weld(), simplify({ simplifier: MeshoptSimplifier, ratio: 0.42, error: 0.004 }), prune(), dedup(), quantize({ quantizePosition: 14, quantizeNormal: 10 }));
let tris = 0; for (const mesh of root.listMeshes()) for (const p of mesh.listPrimitives()) tris += p.getIndices().getCount() / 3;
writeFileSync(out, JSON.stringify({ credit: 'Cesium Man © Cesium, CC BY 4.0 (modified)', glb: Buffer.from(gzipSync(await io.writeBinary(doc), { level: 9 })).toString('base64') })); console.log('tris', tris, 'ext', root.listExtensionsUsed().map(e => e.extensionName).join(','));
