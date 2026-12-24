/* ==========================================================================
   Island Loop · 3D island (Three.js r160, loaded locally from assets/vendor)
   - Low-poly terrain built from the real outline of Sri Lanka
   - Animated shader ocean, compass ring, clouds, stars
   - Glowing destination pins (raycast hover + click), animated 3D flight arcs
   - Orbit / zoom / pinch controls, auto-rotate, dusk ↔ day lighting
   - Graceful 2D-canvas fallback when WebGL is unavailable
   ========================================================================== */
import * as THREE from '../vendor/three.module.min.js';

const BOOT = window.__IL__ || {};
const DESTS = Array.isArray(BOOT.destinations) ? BOOT.destinations : [];
const wrap = document.getElementById('globeWrap');
let canvas = document.getElementById('isle');
const labelsEl = document.getElementById('pinLabels');
const CALM = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* ---------- Sri Lanka outline [lon, lat] ---------- */
const OUT = [
  [80.22, 9.83], [80.45, 9.74], [80.70, 9.45], [80.92, 9.20], [81.12, 8.88], [81.30, 8.62], [81.40, 8.35],
  [81.52, 8.05], [81.72, 7.72], [81.85, 7.35], [81.88, 6.98], [81.85, 6.75], [81.70, 6.45], [81.52, 6.30],
  [81.30, 6.18], [81.12, 6.10], [80.85, 5.97], [80.60, 5.91], [80.44, 5.94], [80.30, 5.98], [80.20, 6.02],
  [80.08, 6.14], [79.98, 6.42], [79.88, 6.75], [79.83, 6.95], [79.82, 7.20], [79.78, 7.60], [79.76, 7.95],
  [79.70, 8.22], [79.86, 8.10], [79.90, 8.45], [79.87, 8.95], [80.05, 9.25], [79.95, 9.45], [79.90, 9.62],
  [79.96, 9.78], [80.15, 9.85]
];

function inside(x, y) {
  let c = false;
  for (let i = 0, j = OUT.length - 1; i < OUT.length; j = i++) {
    const [a, b] = OUT[i], [d, e] = OUT[j];
    if ((b > y) !== (e > y) && x < ((d - a) * (y - b)) / (e - b) + a) c = !c;
  }
  return c;
}
const gauss = (x, y, a, b, r) => Math.exp(-((x - a) ** 2 + (y - b) ** 2) / r);
/* elevation model: central highlands, Knuckles, Adam's Peak, Kandy hills + gentle noise */
const height = (x, y) =>
  Math.max(0.09, 0.12 +
    1.35 * gauss(x, y, 80.72, 6.94, 0.14) +
    0.50 * gauss(x, y, 80.80, 7.45, 0.07) +
    0.36 * gauss(x, y, 80.52, 6.80, 0.05) +
    0.30 * gauss(x, y, 80.64, 7.29, 0.05) +
    0.14 * gauss(x, y, 81.15, 7.05, 0.09) +
    0.05 * Math.sin(x * 23) * Math.cos(y * 19));
const to3 = (lon, lat, h) => [(lon - 80.77) * 2.2, h, -(lat - 7.87) * 2.2];

/* pin screen-space info shared by both renderers */
const pinScreen = DESTS.map(d => {
  const [x, h, z] = to3(d.lon, d.lat, height(d.lon, d.lat));
  return { d, pos: [x, h + 0.62, z], x: 0, y: 0, visible: false };
});

/* ==========================================================================
   Labels (HTML overlay, shared)
   ========================================================================== */
const labels = new Map();
if (labelsEl) {
  labelsEl.innerHTML = '';
  for (const d of DESTS) {
    const el = document.createElement('div');
    el.className = 'pin-label';
    el.innerHTML = `${d.icon} ${escapeHtml(d.name)} <small>${escapeHtml(d.type)}</small>`;
    labelsEl.appendChild(el);
    labels.set(d.id, el);
  }
}
function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

let route = Array.isArray(window.__ISLAND_ROUTE__) ? window.__ISLAND_ROUTE__.slice() : [];
let hoverId = -1;
const listeners = { select: [] };
window.Island3D = {
  setRoute(ids) { route = Array.isArray(ids) ? ids.slice() : []; },
  setHover(id) { hoverId = id; },
  reset() {},
  onSelect(fn) { listeners.select.push(fn); }
};

/* ==========================================================================
   Try WebGL (Three.js) — fall back to 2D canvas on failure
   ========================================================================== */
let renderer = null;
try {
  renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
} catch (err) {
  renderer = null;
}

if (renderer) initThree();
else initFallback();

/* ==========================================================================
   THREE.JS SCENE
   ========================================================================== */
function initThree() {
  try {
    runThree();
  } catch (err) {
    console.warn('[Island3D] WebGL scene failed, using 2D fallback:', err);
    try { renderer.dispose(); } catch (e) { /* ignore */ }
    initFallback();
  }
}

function runThree() {
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.shadowMap.enabled = !CALM;
  renderer.shadowMap.type = THREE.PCFSoftShadowMap;
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.toneMapping = THREE.ACESFilmicToneMapping;
  renderer.toneMappingExposure = 1.08;

  const scene = new THREE.Scene();
  const fog = new THREE.FogExp2(0x04141f, 0.016);
  scene.fog = fog;

  const camera = new THREE.PerspectiveCamera(36, 1, 0.1, 160);
  const target = new THREE.Vector3(0, 0.35, 0.05);

  /* ---------- orbit state ---------- */
  const HOME = { theta: -0.62, phi: 0.92, radius: 14.6 };
  const orbit = { theta: HOME.theta, phi: HOME.phi, radius: HOME.radius };
  const goal = { theta: HOME.theta, phi: HOME.phi, radius: HOME.radius };
  let autoRotate = !CALM;
  let lastInteract = -999;
  let dragging = false;

  /* ---------- lights ---------- */
  const hemi = new THREE.HemisphereLight(0x9fe9ff, 0x07202c, 0.85);
  const sun = new THREE.DirectionalLight(0xfff0d0, 2.35);
  sun.position.set(7, 12, 6.5);
  sun.castShadow = !CALM;
  sun.shadow.mapSize.set(1024, 1024);
  sun.shadow.camera.left = -6.5;
  sun.shadow.camera.right = 6.5;
  sun.shadow.camera.top = 7.5;
  sun.shadow.camera.bottom = -7.5;
  sun.shadow.camera.near = 1;
  sun.shadow.camera.far = 34;
  sun.shadow.bias = -0.0012;
  const rim = new THREE.DirectionalLight(0x2ee6c0, 1.15);
  rim.position.set(-9, 5, -8);
  scene.add(hemi, sun, rim);

  /* ---------- procedural textures ---------- */
  const softDot = makeSoftDotTexture();
  const glowTex = softDot;

  function makeSoftDotTexture() {
    const c = document.createElement('canvas');
    c.width = c.height = 128;
    const g = c.getContext('2d');
    const grad = g.createRadialGradient(64, 64, 0, 64, 64, 64);
    grad.addColorStop(0, 'rgba(255,255,255,1)');
    grad.addColorStop(0.28, 'rgba(255,255,255,.72)');
    grad.addColorStop(0.6, 'rgba(255,255,255,.18)');
    grad.addColorStop(1, 'rgba(255,255,255,0)');
    g.fillStyle = grad;
    g.fillRect(0, 0, 128, 128);
    const tex = new THREE.CanvasTexture(c);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
  }

  function makeCloudTexture() {
    const c = document.createElement('canvas');
    c.width = 256; c.height = 128;
    const g = c.getContext('2d');
    const blobs = [[70, 72, 46], [112, 58, 52], [156, 66, 46], [196, 78, 34], [96, 84, 40], [142, 86, 42]];
    for (const [x, y, r] of blobs) {
      const grad = g.createRadialGradient(x, y, 0, x, y, r);
      grad.addColorStop(0, 'rgba(255,255,255,.55)');
      grad.addColorStop(0.65, 'rgba(255,255,255,.16)');
      grad.addColorStop(1, 'rgba(255,255,255,0)');
      g.fillStyle = grad;
      g.fillRect(0, 0, 256, 128);
    }
    const tex = new THREE.CanvasTexture(c);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
  }

  function makeCompassTexture() {
    const size = 1024, c = document.createElement('canvas');
    c.width = c.height = size;
    const g = c.getContext('2d');
    g.translate(size / 2, size / 2);
    for (let i = 0; i < 72; i++) {
      const a = (i / 72) * Math.PI * 2;
      const major = i % 6 === 0;
      const r1 = major ? 452 : 468, r2 = 492;
      g.beginPath();
      g.moveTo(Math.cos(a) * r1, Math.sin(a) * r1);
      g.lineTo(Math.cos(a) * r2, Math.sin(a) * r2);
      g.strokeStyle = major ? 'rgba(160,244,228,.62)' : 'rgba(120,220,205,.32)';
      g.lineWidth = major ? 4 : 2;
      g.stroke();
    }
    g.beginPath();
    g.arc(0, 0, 446, 0, Math.PI * 2);
    g.strokeStyle = 'rgba(90,200,190,.22)';
    g.lineWidth = 2;
    g.stroke();
    g.font = '700 40px Sora, system-ui, sans-serif';
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    g.fillStyle = 'rgba(255,200,87,.85)';
    [['N', 0, -1], ['E', 1, 0], ['S', 0, 1], ['W', -1, 0]].forEach(([ch, dx, dy]) => {
      g.fillText(ch, dx * 404, dy * 404);
    });
    const tex = new THREE.CanvasTexture(c);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.anisotropy = 4;
    return tex;
  }

  /* ---------- water (shader ocean) ---------- */
  const waterUniforms = {
    uTime: { value: 0 },
    uDeep: { value: new THREE.Color('#041b2b') },
    uShallow: { value: new THREE.Color('#0d5872') },
    uCrest: { value: new THREE.Color('#8df0e6') }
  };
  const waterMat = new THREE.ShaderMaterial({
    uniforms: waterUniforms,
    transparent: true,
    depthWrite: false,
    vertexShader: `
      uniform float uTime;
      varying vec3 vPos;
      varying float vWave;
      float wave(vec2 p) {
        return sin(p.x * 0.85 + uTime * 1.05) * 0.06
             + sin(p.y * 1.15 - uTime * 0.85) * 0.045
             + sin((p.x + p.y) * 2.3 + uTime * 1.6) * 0.018;
      }
      void main() {
        vec3 p = position;
        vWave = wave(p.xz);
        p.y += vWave;
        vPos = p;
        gl_Position = projectionMatrix * modelViewMatrix * vec4(p, 1.0);
      }
    `,
    fragmentShader: `
      uniform float uTime;
      uniform vec3 uDeep;
      uniform vec3 uShallow;
      uniform vec3 uCrest;
      varying vec3 vPos;
      varying float vWave;
      void main() {
        float dist = length(vPos.xz);
        float t = smoothstep(3.2, 10.5, dist);
        vec3 col = mix(uShallow, uDeep, t);
        float ripple = sin(vPos.x * 3.1 + uTime * 1.4) * sin(vPos.z * 2.7 - uTime * 1.1);
        col += uCrest * 0.055 * ripple;
        col += uCrest * smoothstep(0.072, 0.115, vWave) * 0.42;
        float alpha = (1.0 - smoothstep(12.0, 19.5, dist)) * 0.97;
        gl_FragColor = vec4(col, alpha);
      }
    `
  });
  const waterGeo = new THREE.PlaneGeometry(46, 46, 150, 150);
  waterGeo.rotateX(-Math.PI / 2);
  const water = new THREE.Mesh(waterGeo, waterMat);
  water.position.y = -0.22;
  water.renderOrder = 1;
  scene.add(water);

  /* ---------- compass ring on the sea ---------- */
  const compass = new THREE.Mesh(
    new THREE.PlaneGeometry(15.6, 15.6),
    new THREE.MeshBasicMaterial({ map: makeCompassTexture(), transparent: true, opacity: 0.85, depthWrite: false })
  );
  compass.rotation.x = -Math.PI / 2;
  compass.position.y = 0.09;
  compass.renderOrder = 2;
  scene.add(compass);

  /* ---------- island: sand shelf + cliff (extruded outline) ---------- */
  const shape = new THREE.Shape();
  OUT.forEach(([lon, lat], i) => {
    const [x, , z] = to3(lon, lat, 0);
    if (i === 0) shape.moveTo(x, -z); else shape.lineTo(x, -z);
  });
  shape.closePath();
  const shelfGeo = new THREE.ExtrudeGeometry(shape, { depth: 0.92, bevelEnabled: false, curveSegments: 1 });
  shelfGeo.rotateX(-Math.PI / 2);
  shelfGeo.translate(0, -0.86, 0); // top shelf at y = 0.06
  const sandMat = new THREE.MeshStandardMaterial({ color: 0xd3bd86, roughness: 0.95, metalness: 0 });
  const cliffMat = new THREE.MeshStandardMaterial({ color: 0x6a5138, roughness: 1, metalness: 0 });
  const shelf = new THREE.Mesh(shelfGeo, [sandMat, cliffMat]);
  shelf.receiveShadow = !CALM;
  shelf.castShadow = !CALM;
  scene.add(shelf);

  /* ---------- low-poly terrain grid ---------- */
  const S = 0.055;
  const lon0 = 79.62, lon1 = 81.98, lat0 = 5.82, lat1 = 9.95;
  const nx = Math.ceil((lon1 - lon0) / S), ny = Math.ceil((lat1 - lat0) / S);
  const isIn = new Uint8Array(nx * ny);
  for (let i = 0; i < nx; i++) {
    for (let j = 0; j < ny; j++) {
      const lon = lon0 + (i + 0.5) * S, lat = lat0 + (j + 0.5) * S;
      isIn[j * nx + i] = inside(lon, lat) ? 1 : 0;
    }
  }
  const cellIn = (i, j) => i >= 0 && j >= 0 && i < nx && j < ny && isIn[j * nx + i] === 1;
  const coastalCell = (i, j) => {
    for (let di = -1; di <= 1; di++) for (let dj = -1; dj <= 1; dj++) {
      if (!cellIn(i + di, j + dj)) return true;
    }
    return false;
  };
  const palette = {
    sand: new THREE.Color('#d7c28c'),
    low: new THREE.Color('#4fae72'),
    forest: new THREE.Color('#2c8a5c'),
    high: new THREE.Color('#5d9a58'),
    tea: new THREE.Color('#9aa45f'),
    rock: new THREE.Color('#cfc19b')
  };
  const tmpCol = new THREE.Color();
  const hash = (a, b, c) => {
    const s = Math.sin(a * 127.1 + b * 311.7 + c * 74.7) * 43758.5453;
    return s - Math.floor(s);
  };
  function terrainColor(h, coastal, i, j, tri) {
    if (coastal && h < 0.34) tmpCol.copy(palette.sand);
    else if (h < 0.42) tmpCol.copy(palette.low);
    else if (h < 0.75) tmpCol.copy(palette.forest);
    else if (h < 1.05) tmpCol.copy(palette.high);
    else if (h < 1.36) tmpCol.copy(palette.tea);
    else tmpCol.copy(palette.rock);
    const v = 0.9 + hash(i, j, tri) * 0.22;
    return [tmpCol.r * v, tmpCol.g * v, tmpCol.b * v];
  }

  const pos = [], col = [];
  function pushTri(a, b, c) {
    pos.push(a[0], a[1], a[2], b[0], b[1], b[2], c[0], c[1], c[2]);
    col.push(a[3], a[4], a[5], b[3], b[4], b[5], c[3], c[4], c[5]);
  }
  for (let i = 0; i < nx; i++) {
    for (let j = 0; j < ny; j++) {
      if (!cellIn(i, j)) continue;
      const la = lon0 + i * S, lb = lon0 + (i + 1) * S, pa = lat0 + j * S, pb = lat0 + (j + 1) * S;
      const P = (lon, lat) => {
        const h = height(lon, lat);
        const [x, y, z] = to3(lon, lat, h);
        return [x, y, z, h];
      };
      const A = P(la, pa), B = P(lb, pa), C = P(lb, pb), D = P(la, pb);
      const coast = coastalCell(i, j);
      const t1h = (A[3] + B[3] + C[3]) / 3;
      const t2h = (A[3] + C[3] + D[3]) / 3;
      const c1 = terrainColor(t1h, coast, i, j, 1);
      const c2 = terrainColor(t2h, coast, i, j, 2);
      pushTri([A[0], A[1], A[2], ...c1], [B[0], B[1], B[2], ...c1], [C[0], C[1], C[2], ...c1]);
      pushTri([A[0], A[1], A[2], ...c2], [C[0], C[1], C[2], ...c2], [D[0], D[1], D[2], ...c2]);
    }
  }
  const terrainGeo = new THREE.BufferGeometry();
  terrainGeo.setAttribute('position', new THREE.Float32BufferAttribute(pos, 3));
  terrainGeo.setAttribute('color', new THREE.Float32BufferAttribute(col, 3));
  terrainGeo.computeVertexNormals();
  const terrainMat = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.92, metalness: 0.02, flatShading: true });
  const terrain = new THREE.Mesh(terrainGeo, terrainMat);
  terrain.castShadow = !CALM;
  terrain.receiveShadow = !CALM;
  scene.add(terrain);

  /* ---------- soft cloud sprites ---------- */
  const cloudTex = makeCloudTexture();
  const clouds = [];
  for (let i = 0; i < 5; i++) {
    const mat = new THREE.SpriteMaterial({ map: cloudTex, transparent: true, opacity: 0.16, depthWrite: false });
    const s = new THREE.Sprite(mat);
    const ang = (i / 5) * Math.PI * 2 + 0.6;
    const rad = 6.4 + (i % 3) * 0.9;
    s.position.set(Math.cos(ang) * rad, 2.9 + (i % 2) * 0.5, Math.sin(ang) * rad);
    const sc = 3.4 + (i % 3) * 0.7;
    s.scale.set(sc, sc * 0.48, 1);
    s.userData = { ang, rad, speed: 0.018 + i * 0.006, baseY: s.position.y };
    scene.add(s);
    clouds.push(s);
  }

  /* ---------- stars ---------- */
  const starGeo = new THREE.BufferGeometry();
  const starPos = [];
  for (let i = 0; i < 420; i++) {
    const th = Math.random() * Math.PI * 2;
    const ph = Math.acos(0.08 + Math.random() * 0.9); // upper dome
    const r = 46;
    starPos.push(r * Math.sin(ph) * Math.cos(th), r * Math.cos(ph) * 0.9 + 2, r * Math.sin(ph) * Math.sin(th));
  }
  starGeo.setAttribute('position', new THREE.Float32BufferAttribute(starPos, 3));
  const starMat = new THREE.PointsMaterial({ map: softDot, size: 0.55, transparent: true, opacity: 0.75, depthWrite: false, color: 0xcdefff, blending: THREE.AdditiveBlending, fog: false, sizeAttenuation: true });
  const stars = new THREE.Points(starGeo, starMat);
  scene.add(stars);

  /* ---------- sea sparkles ---------- */
  const sparkGeo = new THREE.BufferGeometry();
  const sparkPos = [];
  for (let i = 0; i < 130; i++) {
    const a = Math.random() * Math.PI * 2, r = 4.6 + Math.random() * 8.2;
    sparkPos.push(Math.cos(a) * r, 0.06, Math.sin(a) * r);
  }
  sparkGeo.setAttribute('position', new THREE.Float32BufferAttribute(sparkPos, 3));
  const sparkMat = new THREE.PointsMaterial({ map: softDot, size: 0.22, transparent: true, opacity: 0.5, depthWrite: false, color: 0xbff8ef, blending: THREE.AdditiveBlending, sizeAttenuation: true });
  const sparkles = new THREE.Points(sparkGeo, sparkMat);
  scene.add(sparkles);

  /* ---------- destination pins ---------- */
  const TEAL = new THREE.Color('#2ee6c0');
  const GOLD = new THREE.Color('#ffc857');
  const HOVER = new THREE.Color('#ffffff');
  const pins = [];
  const hits = [];
  const glowMatBase = softDot;
  for (const d of DESTS) {
    const [px, py, pz] = to3(d.lon, d.lat, height(d.lon, d.lat));
    const group = new THREE.Group();
    group.position.set(px, py, pz);

    const mat = new THREE.MeshStandardMaterial({ color: TEAL.clone(), emissive: TEAL.clone(), emissiveIntensity: 0.65, roughness: 0.35, metalness: 0.25 });
    const ringMat = new THREE.MeshBasicMaterial({ color: TEAL.clone(), transparent: true, opacity: 0.75, side: THREE.DoubleSide, depthWrite: false });
    const haloMat = new THREE.SpriteMaterial({ map: glowMatBase, color: TEAL.clone(), transparent: true, opacity: 0.55, depthWrite: false, blending: THREE.AdditiveBlending });

    const ring = new THREE.Mesh(new THREE.RingGeometry(0.1, 0.15, 28), ringMat);
    ring.rotation.x = -Math.PI / 2;
    ring.position.y = 0.02;

    const stem = new THREE.Mesh(new THREE.CylinderGeometry(0.018, 0.018, 0.44, 6), mat);
    stem.position.y = 0.24;

    const head = new THREE.Mesh(new THREE.OctahedronGeometry(0.12, 0), mat);
    head.position.y = 0.58;
    head.scale.set(0.9, 1.35, 0.9);
    head.castShadow = false;

    const halo = new THREE.Sprite(haloMat);
    halo.position.y = 0.58;
    halo.scale.set(0.85, 0.85, 1);

    const hit = new THREE.Mesh(new THREE.SphereGeometry(0.36, 10, 8), new THREE.MeshBasicMaterial({ transparent: true, opacity: 0, depthWrite: false }));
    hit.position.y = 0.5;
    hit.userData.destId = d.id;
    hits.push(hit);

    group.add(ring, stem, head, halo, hit);
    scene.add(group);
    pins.push({ d, group, mat, ringMat, haloMat, ring, stem, head, halo, baseY: 0.58, phase: Math.random() * Math.PI * 2 });
  }

  /* ---------- route arcs ---------- */
  const routeGroup = new THREE.Group();
  scene.add(routeGroup);
  const arcMat = new THREE.MeshBasicMaterial({ color: 0xffc857, transparent: true, opacity: 0.92 });
  const cometMat = new THREE.MeshBasicMaterial({ color: 0xfff3c4 });
  const comet = new THREE.Mesh(new THREE.SphereGeometry(0.075, 12, 10), cometMat);
  const cometHaloMat = new THREE.SpriteMaterial({ map: glowTex, color: 0xffd978, transparent: true, opacity: 0.9, depthWrite: false, blending: THREE.AdditiveBlending });
  const cometHalo = new THREE.Sprite(cometHaloMat);
  cometHalo.scale.set(0.75, 0.75, 1);
  comet.add(cometHalo);
  comet.visible = false;
  scene.add(comet);
  let arcCurve = null;

  function pinTip(id) {
    const p = pins.find(x => x.d.id === id);
    if (!p) return null;
    return new THREE.Vector3(p.group.position.x, p.group.position.y + 0.66, p.group.position.z);
  }

  function rebuildRoute() {
    // dispose old tubes
    for (const m of routeGroup.children.slice()) {
      m.geometry.dispose();
      routeGroup.remove(m);
    }
    const ids = route.filter(id => pinTip(id));
    arcCurve = null;
    comet.visible = false;
    if (ids.length < 2) return;
    const allPts = [];
    for (let i = 0; i < ids.length - 1; i++) {
      const a = pinTip(ids[i]), b = pinTip(ids[i + 1]);
      const dist = a.distanceTo(b);
      const mid = a.clone().lerp(b, 0.5);
      mid.y += 0.75 + dist * 0.16;
      const curve = new THREE.QuadraticBezierCurve3(a, mid, b);
      const pts = curve.getPoints(26);
      const tube = new THREE.Mesh(new THREE.TubeGeometry(curve, 30, 0.022, 6, false), arcMat);
      routeGroup.add(tube);
      for (let k = (i === 0 ? 0 : 1); k < pts.length; k++) allPts.push(pts[k]);
    }
    if (allPts.length > 2) {
      arcCurve = new THREE.CatmullRomCurve3(allPts, false, 'catmullrom', 0.2);
      comet.visible = true;
    }
  }

  function applyPinStyles() {
    const sel = new Set(route);
    for (const p of pins) {
      const on = sel.has(p.d.id);
      const hov = hoverId === p.d.id;
      const c = hov ? HOVER : on ? GOLD : TEAL;
      p.mat.color.copy(c);
      p.mat.emissive.copy(c);
      p.mat.emissiveIntensity = on || hov ? 1.05 : 0.62;
      p.ringMat.color.copy(c);
      p.haloMat.color.copy(c);
      p.haloMat.opacity = on ? 0.8 : hov ? 0.75 : 0.45;
      const el = labels.get(p.d.id);
      if (el) {
        el.classList.toggle('on', on || hov);
        el.classList.toggle('gold', on && !hov);
      }
    }
  }
  applyPinStyles();

  /* ---------- theme (dusk ↔ day) ---------- */
  const THEMES = {
    dusk: { fog: new THREE.Color('#04141f'), hemiSky: new THREE.Color('#9fe9ff'), hemiGround: new THREE.Color('#07202c'), hemiI: 0.85, sunC: new THREE.Color('#fff0d0'), sunI: 2.35, deep: new THREE.Color('#041b2b'), shallow: new THREE.Color('#0d5872'), stars: 0.75, cloud: 0.15, exposure: 1.08, rimI: 1.15 },
    day: { fog: new THREE.Color('#123f57'), hemiSky: new THREE.Color('#d8f6ff'), hemiGround: new THREE.Color('#0c3344'), hemiI: 1.25, sunC: new THREE.Color('#fff8e8'), sunI: 2.95, deep: new THREE.Color('#0a4864'), shallow: new THREE.Color('#27a6ba'), stars: 0.0, cloud: 0.24, exposure: 1.16, rimI: 0.55 }
  };
  let themeTarget = 0; // 0 = dusk, 1 = day
  let themeMix = 0;
  const tc = { fog: new THREE.Color(), hemiSky: new THREE.Color(), hemiGround: new THREE.Color(), sunC: new THREE.Color(), deep: new THREE.Color(), shallow: new THREE.Color() };

  function applyThemeMix(m) {
    const A = THEMES.dusk, B = THEMES.day;
    tc.fog.lerpColors(A.fog, B.fog, m);
    tc.hemiSky.lerpColors(A.hemiSky, B.hemiSky, m);
    tc.hemiGround.lerpColors(A.hemiGround, B.hemiGround, m);
    tc.sunC.lerpColors(A.sunC, B.sunC, m);
    tc.deep.lerpColors(A.deep, B.deep, m);
    tc.shallow.lerpColors(A.shallow, B.shallow, m);
    fog.color.copy(tc.fog);
    hemi.color.copy(tc.hemiSky);
    hemi.groundColor.copy(tc.hemiGround);
    hemi.intensity = A.hemiI + (B.hemiI - A.hemiI) * m;
    sun.color.copy(tc.sunC);
    sun.intensity = A.sunI + (B.sunI - A.sunI) * m;
    rim.intensity = A.rimI + (B.rimI - A.rimI) * m;
    waterUniforms.uDeep.value.copy(tc.deep);
    waterUniforms.uShallow.value.copy(tc.shallow);
    starMat.opacity = A.stars + (B.stars - A.stars) * m;
    stars.visible = starMat.opacity > 0.02;
    renderer.toneMappingExposure = A.exposure + (B.exposure - A.exposure) * m;
    for (const c of clouds) c.material.opacity = A.cloud + (B.cloud - A.cloud) * m;
  }

  /* ---------- sizing ---------- */
  let W = 1, H = 1;
  function resize() {
    const r = wrap.getBoundingClientRect();
    W = Math.max(1, r.width);
    H = Math.max(1, r.height);
    const dpr = Math.min(window.devicePixelRatio || 1, W < 720 ? 1.6 : 2);
    renderer.setPixelRatio(dpr);
    renderer.setSize(W, H, false);
    camera.aspect = W / H;
    // pull the camera back a little on narrow/tall canvases so the island fits
    camera.fov = W / H < 0.9 ? 46 : 36;
    camera.updateProjectionMatrix();
  }
  resize();
  if (window.ResizeObserver) new ResizeObserver(resize).observe(wrap);
  else window.addEventListener('resize', resize);

  /* ---------- pointer controls ---------- */
  const pointers = new Map();
  let downPos = null, moved = 0, pinchStart = 0, pinchRadius = 0, lastHoverCheck = 0;
  const raycaster = new THREE.Raycaster();
  const ndc = new THREE.Vector2();

  function pickAt(clientX, clientY) {
    const r = canvas.getBoundingClientRect();
    ndc.x = ((clientX - r.left) / r.width) * 2 - 1;
    ndc.y = -((clientY - r.top) / r.height) * 2 + 1;
    raycaster.setFromCamera(ndc, camera);
    const inter = raycaster.intersectObjects(hits, false);
    return inter.length ? inter[0].object.userData.destId : -1;
  }

  function setOrbitFromPointers() {
    lastInteract = clock.elapsed;
  }

  canvas.addEventListener('pointerdown', e => {
    pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    try { canvas.setPointerCapture(e.pointerId); } catch (err) { /* ignore */ }
    if (pointers.size === 1) {
      downPos = { x: e.clientX, y: e.clientY };
      moved = 0;
      dragging = false;
    } else if (pointers.size === 2) {
      const [a, b] = [...pointers.values()];
      pinchStart = Math.hypot(a.x - b.x, a.y - b.y) || 1;
      pinchRadius = goal.radius;
      dragging = true;
    }
  });

  canvas.addEventListener('pointermove', e => {
    const prev = pointers.get(e.pointerId);
    if (prev) {
      const dx = e.clientX - prev.x, dy = e.clientY - prev.y;
      pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
      if (pointers.size === 2) {
        const [a, b] = [...pointers.values()];
        const d = Math.hypot(a.x - b.x, a.y - b.y) || 1;
        goal.radius = Math.max(8.4, Math.min(20, pinchRadius * (pinchStart / d)));
        lastInteract = clock.elapsed;
        return;
      }
      moved += Math.abs(dx) + Math.abs(dy);
      if (moved > 4) {
        dragging = true;
        canvas.classList.add('grabbing');
        goal.theta -= dx * 0.0062;
        goal.phi = Math.max(0.36, Math.min(1.34, goal.phi - dy * 0.0042));
        lastInteract = clock.elapsed;
        hoverId = -1;
        applyPinStyles();
      }
      return;
    }
    // hover (mouse only)
    if (e.pointerType === 'mouse') {
      const id = pickAt(e.clientX, e.clientY);
      if (id !== hoverId) {
        hoverId = id;
        applyPinStyles();
      }
      canvas.style.cursor = hoverId >= 0 ? 'pointer' : 'grab';
    }
  });

  function endPointer(e) {
    const had = pointers.has(e.pointerId);
    pointers.delete(e.pointerId);
    if (!had) return;
    canvas.classList.remove('grabbing');
    if (pointers.size === 0) {
      if (!dragging && moved <= 5 && e.type === 'pointerup') {
        const id = pickAt(e.clientX, e.clientY);
        if (id >= 0) {
          hoverId = id;
          applyPinStyles();
          listeners.select.forEach(fn => fn(id));
          if (typeof window.__onIslandSelect === 'function') window.__onIslandSelect(id);
        }
      }
      dragging = false;
      downPos = null;
      lastInteract = clock.elapsed;
    }
  }
  canvas.addEventListener('pointerup', endPointer);
  canvas.addEventListener('pointercancel', endPointer);
  canvas.addEventListener('pointerleave', () => {
    if (!pointers.size && hoverId >= 0) {
      hoverId = -1;
      applyPinStyles();
    }
  });
  canvas.addEventListener('wheel', e => {
    e.preventDefault();
    goal.radius = Math.max(8.4, Math.min(20, goal.radius * Math.exp(e.deltaY * 0.0011)));
    lastInteract = clock.elapsed;
  }, { passive: false });

  /* ---------- HUD buttons ---------- */
  const btnRotate = document.getElementById('btnRotate');
  const btnTheme = document.getElementById('btnTheme');
  const btnReset = document.getElementById('btnReset');
  function syncRotateBtn() {
    if (!btnRotate) return;
    btnRotate.setAttribute('aria-pressed', autoRotate ? 'true' : 'false');
    btnRotate.classList.toggle('off', !autoRotate);
    const sp = btnRotate.querySelector('span');
    if (sp) sp.textContent = autoRotate ? 'Auto-rotate' : 'Paused';
  }
  syncRotateBtn();
  if (btnRotate) btnRotate.addEventListener('click', () => {
    autoRotate = !autoRotate;
    lastInteract = -999;
    syncRotateBtn();
  });
  if (btnTheme) btnTheme.addEventListener('click', () => {
    themeTarget = themeTarget ? 0 : 1;
    wrap.dataset.theme = themeTarget ? 'day' : 'dusk';
    const sp = btnTheme.querySelector('span');
    if (sp) sp.textContent = themeTarget ? 'Day' : 'Dusk';
    btnTheme.firstChild.textContent = themeTarget ? '☀ ' : '☾ ';
  });
  if (btnReset) btnReset.addEventListener('click', () => {
    goal.theta = HOME.theta;
    goal.phi = HOME.phi;
    goal.radius = HOME.radius;
    lastInteract = clock.elapsed;
  });

  /* ---------- visibility ---------- */
  let inView = true;
  if (window.IntersectionObserver) {
    new IntersectionObserver(entries => {
      inView = entries[0].isIntersecting;
    }, { threshold: 0.02 }).observe(wrap);
  }

  /* ---------- render loop ---------- */
  const clock = { elapsed: 0, last: performance.now() };
  const tmpVec = new THREE.Vector3();
  const camColor = new THREE.Color();
  let routeDirty = true;

  function frame(now) {
    requestAnimationFrame(frame);
    const dt = Math.min(0.05, (now - clock.last) / 1000);
    clock.last = now;
    if (document.hidden || !inView) return;
    clock.elapsed += dt;
    const t = clock.elapsed;

    // route changes (app.js bumps the version through Island3D.setRoute)
    if (stateRouteVersion !== lastRouteVersion) {
      lastRouteVersion = stateRouteVersion;
      rebuildRoute();
      applyPinStyles();
    }

    // auto-rotate resumes after 2.8s idle
    if (autoRotate && !dragging && t - lastInteract > 2.8) {
      goal.theta += dt * 0.085;
    }
    // damping
    const k = 1 - Math.exp(-dt * 7.5);
    orbit.theta += (goal.theta - orbit.theta) * k;
    orbit.phi += (goal.phi - orbit.phi) * k;
    orbit.radius += (goal.radius - orbit.radius) * k;

    // theme lerp
    if (Math.abs(themeMix - themeTarget) > 0.001) {
      themeMix += (themeTarget - themeMix) * (1 - Math.exp(-dt * 4));
      applyThemeMix(themeMix);
    }

    // camera
    const sp = Math.sin(orbit.phi), cp = Math.cos(orbit.phi);
    camera.position.set(
      target.x + orbit.radius * sp * Math.sin(orbit.theta),
      target.y + orbit.radius * cp,
      target.z + orbit.radius * sp * Math.cos(orbit.theta)
    );
    camera.lookAt(target);

    // water + compass + clouds + stars + comet
    waterUniforms.uTime.value = t;
    compass.rotation.z = t * 0.012;
    for (const c of clouds) {
      const u = c.userData;
      u.ang += dt * u.speed;
      c.position.x = Math.cos(u.ang) * u.rad;
      c.position.z = Math.sin(u.ang) * u.rad;
      c.position.y = u.baseY + Math.sin(t * 0.4 + u.rad) * 0.12;
    }
    stars.rotation.y = t * 0.006;
    sparkles.rotation.y = -t * 0.02;
    if (arcCurve) {
      const rt = (t * 0.085) % 1;
      arcCurve.getPointAt(rt, tmpVec);
      comet.position.copy(tmpVec);
      const pulse = 0.72 + Math.sin(t * 6) * 0.14;
      cometHalo.scale.set(pulse, pulse, 1);
    }

    // pins: bob + spin selected pins
    const sel = new Set(route);
    for (let i = 0; i < pins.length; i++) {
      const p = pins[i];
      const on = sel.has(p.d.id);
      const hov = hoverId === p.d.id;
      p.head.rotation.y = t * (on ? 1.5 : 0.5) + p.phase;
      const bob = on ? Math.sin(t * 2.2 + p.phase) * 0.03 : 0;
      p.head.position.y = p.baseY + bob;
      p.halo.position.y = p.baseY + bob;
      const hs = (on ? 1.05 : hov ? 1.0 : 0.78) + Math.sin(t * 2.6 + p.phase) * (on ? 0.12 : 0.04);
      p.halo.scale.set(hs, hs, 1);
      const rs = 1 + (on ? Math.sin(t * 2.4 + p.phase) * 0.18 : 0);
      p.ring.scale.set(rs, rs, 1);
      p.halo.material.opacity = (on ? 0.82 : hov ? 0.78 : 0.46) + Math.sin(t * 3 + p.phase) * 0.06;
    }

    renderer.render(scene, camera);

    // projected labels
    if (labelsEl) {
      for (const p of pins) {
        tmpVec.set(p.group.position.x, p.group.position.y + 0.78, p.group.position.z).project(camera);
        const el = labels.get(p.d.id);
        if (!el) continue;
        const sx = (tmpVec.x * 0.5 + 0.5) * W;
        const sy = (-tmpVec.y * 0.5 + 0.5) * H;
        el.style.transform = `translate3d(${sx.toFixed(1)}px, ${sy.toFixed(1)}px, 0) translate(-50%, -100%)`;
      }
    }
  }

  /* route version tracking: wrap window.Island3D.setRoute via polling array identity */
  let lastRouteVersion = 0;
  let stateRouteVersion = 1;
  const originalSetRoute = window.Island3D.setRoute;
  window.Island3D.setRoute = function (ids) {
    originalSetRoute(ids);
    stateRouteVersion++;
    applyPinStyles();
  };
  window.Island3D.setHover = function (id) {
    hoverId = Number(id);
    applyPinStyles();
  };
  window.Island3D.reset = function () {
    goal.theta = HOME.theta;
    goal.phi = HOME.phi;
    goal.radius = HOME.radius;
    lastInteract = clock.elapsed;
  };
  window.Island3D.isWebGL = true;
  rebuildRoute();
  applyThemeMix(0);
  requestAnimationFrame(frame);
  window.dispatchEvent(new CustomEvent('islandready'));
}

/* ==========================================================================
   FALLBACK · crisp 2D-canvas projection (used only if WebGL fails)
   ========================================================================== */
function initFallback() {
  // A canvas that already handed out a WebGL context cannot give a 2d context —
  // replace it with a fresh canvas in that case.
  let ctx = canvas.getContext('2d');
  if (!ctx) {
    const fresh = canvas.cloneNode(false);
    canvas.replaceWith(fresh);
    canvas = fresh;
    ctx = canvas.getContext('2d');
  }
  if (!ctx) return;
  wrap.classList.add('is-fallback');

  const S = 0.08;
  const tris = [];
  for (let x = 79.6; x < 82.0; x += S) {
    for (let y = 5.85; y < 9.9; y += S) {
      const q = [[x, y], [x + S, y], [x + S, y + S], [x, y + S]];
      for (const t of [[q[0], q[1], q[2]], [q[0], q[2], q[3]]]) {
        const cx = (t[0][0] + t[1][0] + t[2][0]) / 3, cy = (t[0][1] + t[1][1] + t[2][1]) / 3;
        if (!inside(cx, cy)) continue;
        const h = height(cx, cy);
        tris.push({
          v: t.map(([a, b]) => to3(a, b, height(a, b))),
          col: h > 1.36 ? [207, 193, 155] : h > 1.05 ? [154, 164, 95] : h > 0.75 ? [93, 154, 88] : h > 0.42 ? [44, 138, 92] : [79, 174, 114]
        });
      }
    }
  }
  const coast = OUT.map(([a, b]) => [to3(a, b, height(a, b)), to3(a, b, -0.6)]);

  let yaw = -0.5, pitch = 0.92, zoom = 1, drag = null, moved = 0, idle = -999, autoRotate = !CALM;
  let pinsNow = [], hover = -1, lastVer = 0, ver = 1;
  const origSetRoute = window.Island3D.setRoute;
  window.Island3D.setRoute = function (ids) { origSetRoute(ids); ver++; };
  window.Island3D.isWebGL = false;

  const P3 = ([x, y, z], W, H, sc) => {
    const cs = Math.cos(yaw), sn = Math.sin(yaw), cp = Math.cos(pitch), sp = Math.sin(pitch);
    const X = x * cs + z * sn, Z = -x * sn + z * cs;
    const dep = 15 - (Z * cp + y * sp);
    const f = (15 / dep) * sc * zoom;
    return [W / 2 + X * f, H / 2 + (Z * sp - y * cp) * f - H * 0.02, dep];
  };

  function draw(t) {
    requestAnimationFrame(draw);
    const r = canvas.getBoundingClientRect();
    if (r.bottom < 0 || r.top > innerHeight || document.hidden) return;
    const dpr = Math.min(devicePixelRatio || 1, 2);
    const W = Math.max(1, r.width), H = Math.max(1, r.height);
    if (canvas.width !== Math.round(W * dpr) || canvas.height !== Math.round(H * dpr)) {
      canvas.width = Math.round(W * dpr); canvas.height = Math.round(H * dpr);
    }
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, W, H);
    if (autoRotate && !drag && t - idle > 2800) yaw += 0.0003;
    const sc = Math.min(H / 10.6, W / 7.2);

    if (ver !== lastVer) { lastVer = ver; }

    // water ripples
    ctx.lineWidth = 1;
    for (let k = 1; k < 6; k++) {
      const rad = (k + (t / 2400) % 1) * 1.15;
      ctx.beginPath();
      for (let a = 0; a <= 48; a++) {
        const ang = (a / 48) * Math.PI * 2;
        const p = P3([Math.cos(ang) * rad, -0.22, Math.sin(ang) * rad], W, H, sc);
        a ? ctx.lineTo(p[0], p[1]) : ctx.moveTo(p[0], p[1]);
      }
      ctx.strokeStyle = `rgba(46,230,192,${0.22 * (1 - k / 6)})`;
      ctx.stroke();
    }

    const faces = [];
    coast.forEach((a, i) => {
      const b = coast[(i + 1) % coast.length];
      const q = [a[0], b[0], b[1], a[1]].map(p => P3(p, W, H, sc));
      faces.push({ q, z: (q[0][2] + q[1][2]) / 2 + 0.05, f: '#6a5138' });
    });
    for (const tr of tris) {
      const q = tr.v.map(p => P3(p, W, H, sc));
      const [a, b, c] = tr.v;
      const ux = b[0] - a[0], uy = b[1] - a[1], uz = b[2] - a[2];
      const vx = c[0] - a[0], vy = c[1] - a[1], vz = c[2] - a[2];
      let nx2 = uy * vz - uz * vy, ny2 = uz * vx - ux * vz, nz2 = ux * vy - uy * vx;
      const L = Math.hypot(nx2, ny2, nz2) || 1;
      if (ny2 < 0) { nx2 = -nx2; ny2 = -ny2; nz2 = -nz2; }
      const l = 0.5 + 0.62 * Math.max(0, (nx2 * -0.5 + ny2 * 0.75 + nz2 * 0.3) / L);
      faces.push({ q, z: (q[0][2] + q[1][2] + q[2][2]) / 3, f: `rgb(${tr.col.map(v => Math.min(255, (v * l) | 0)).join(',')})` });
    }
    faces.sort((a, b) => b.z - a.z);
    for (const f of faces) {
      ctx.beginPath();
      f.q.forEach((p, i) => (i ? ctx.lineTo(p[0], p[1]) : ctx.moveTo(p[0], p[1])));
      ctx.closePath();
      ctx.fillStyle = ctx.strokeStyle = f.f;
      ctx.fill();
      ctx.stroke();
    }

    pinsNow = pinScreen.map(ps => {
      const h = height(ps.d.lon, ps.d.lat);
      const a = P3(to3(ps.d.lon, ps.d.lat, h), W, H, sc);
      const b = P3(to3(ps.d.lon, ps.d.lat, h + 0.62), W, H, sc);
      return { a, b, d: ps.d };
    });

    if (route.length > 1) {
      ctx.beginPath();
      route.forEach((id, i) => {
        const p = pinsNow.find(x => x.d.id === id);
        if (!p) return;
        i ? ctx.lineTo(p.b[0], p.b[1]) : ctx.moveTo(p.b[0], p.b[1]);
      });
      ctx.setLineDash([7, 6]);
      ctx.lineDashOffset = -t / 40;
      ctx.strokeStyle = '#ffc857';
      ctx.lineWidth = 2.5;
      ctx.stroke();
      ctx.setLineDash([]);
      ctx.lineWidth = 1;
    }

    [...pinsNow].sort((a, b) => b.a[2] - a.a[2]).forEach(({ a, b, d }) => {
      const on = route.includes(d.id);
      const hov = hover === d.id;
      ctx.beginPath();
      ctx.moveTo(a[0], a[1]);
      ctx.lineTo(b[0], b[1]);
      ctx.strokeStyle = 'rgba(255,255,255,.85)';
      ctx.stroke();
      ctx.beginPath();
      ctx.arc(b[0], b[1], hov ? 9 : on ? 7 : 5, 0, 7);
      ctx.fillStyle = on ? '#ffc857' : '#2ee6c0';
      ctx.fill();
      ctx.strokeStyle = '#04141f';
      ctx.stroke();
      const el = labels.get(d.id);
      if (el) {
        el.style.transform = `translate3d(${b[0].toFixed(1)}px, ${(b[1] - 12).toFixed(1)}px, 0) translate(-50%, -100%)`;
        el.classList.toggle('on', on || hov);
        el.classList.toggle('gold', on && !hov);
      }
    });
  }

  const hit = e => {
    const r = canvas.getBoundingClientRect();
    const x = e.clientX - r.left, y = e.clientY - r.top;
    let best = -1, bd = 22;
    for (const k of pinsNow) {
      const d = Math.hypot(k.b[0] - x, k.b[1] - y);
      if (d < bd) { bd = d; best = k.d.id; }
    }
    return best;
  };
  canvas.addEventListener('pointerdown', e => {
    drag = { x: e.clientX, y: e.clientY };
    moved = 0;
    try { canvas.setPointerCapture(e.pointerId); } catch (err) { /* ignore */ }
  });
  canvas.addEventListener('pointermove', e => {
    if (drag) {
      const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
      moved += Math.abs(dx) + Math.abs(dy);
      yaw += dx * 0.008;
      pitch = Math.max(0.42, Math.min(1.34, pitch + dy * 0.005));
      drag = { x: e.clientX, y: e.clientY };
    } else {
      hover = hit(e);
      canvas.style.cursor = hover < 0 ? 'grab' : 'pointer';
    }
  });
  canvas.addEventListener('pointerup', e => {
    drag = null;
    idle = performance.now();
    if (moved < 8) {
      const id = hit(e);
      if (id >= 0) {
        listeners.select.forEach(fn => fn(id));
        if (typeof window.__onIslandSelect === 'function') window.__onIslandSelect(id);
      }
    }
  });
  canvas.addEventListener('pointercancel', () => { drag = null; });
  canvas.addEventListener('pointerleave', () => { hover = -1; });
  canvas.addEventListener('wheel', e => {
    e.preventDefault();
    zoom = Math.max(0.75, Math.min(1.8, zoom * Math.exp(-e.deltaY * 0.001)));
  }, { passive: false });

  const btnRotate = document.getElementById('btnRotate');
  const btnReset = document.getElementById('btnReset');
  if (btnRotate) btnRotate.addEventListener('click', () => {
    autoRotate = !autoRotate;
    btnRotate.setAttribute('aria-pressed', autoRotate ? 'true' : 'false');
    btnRotate.classList.toggle('off', !autoRotate);
  });
  if (btnReset) btnReset.addEventListener('click', () => { yaw = -0.5; pitch = 0.92; zoom = 1; });

  const fb = document.getElementById('globeFallback');
  if (fb) { fb.hidden = true; fb.innerHTML = ''; }
  window.dispatchEvent(new CustomEvent('islandready'));
  requestAnimationFrame(draw);
}
