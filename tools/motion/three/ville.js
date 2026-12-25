// Ville miniature en 3D (three.js) pour les plans `scene3d` : routes, entrepôt de l'entreprise de livraison,
// boutique du vendeur, maisons des clients, motos qui roulent en traçant leur trajet, cartons qui volent.
// Chaque « temps » (beat) est une fonction pure du temps local : l'image t ne dépend que de t (rendu image par image).
;(function () {
  const W = (window.WORLDS = window.WORLDS || {})

  W.ville = function (THREE, fmt) {
    const scene = new THREE.Scene()
    scene.background = new THREE.Color('#e8d2ac')
    scene.fog = new THREE.Fog('#e8d2ac', 90, 170)

    // Lumière chaude de fin de matinée, ombres douces
    const hemi = new THREE.HemisphereLight('#fff6e8', '#b08a5c', 0.65)
    scene.add(hemi)
    const sun = new THREE.DirectionalLight('#fff1d6', 0.9)
    sun.position.set(-30, 60, 25)
    sun.castShadow = true
    sun.shadow.mapSize.set(2048, 2048)
    Object.assign(sun.shadow.camera, { left: -40, right: 40, top: 40, bottom: -40, near: 1, far: 160 })
    sun.shadow.bias = -0.0008
    scene.add(sun)

    const mat = (color, extra = {}) => new THREE.MeshStandardMaterial({ color, roughness: 0.85, metalness: 0, flatShading: true, ...extra })
    const mesh = (geo, m, shadow = true) => {
      const o = new THREE.Mesh(geo, m)
      o.castShadow = shadow
      o.receiveShadow = true
      return o
    }
    const box = (w, h, d, color) => mesh(new THREE.BoxGeometry(w, h, d), mat(color))

    // Sol et routes (axes : x à droite, z vers la caméra)
    const ground = mesh(new THREE.PlaneGeometry(400, 400), mat('#dcc196'), false)
    ground.rotation.x = -Math.PI / 2
    scene.add(ground)
    const ROADS_X = [-14, 0, 14]
    const ROADS_Z = [-16, 0, 16]
    const road = mat('#5b5f66')
    const line = mat('#f5f0e1')
    ROADS_X.forEach((x) => {
      const r = mesh(new THREE.BoxGeometry(3.2, 0.06, 80), road, false); r.position.set(x, 0.03, 0); scene.add(r)
      for (let z = -38; z < 40; z += 3) { const d = mesh(new THREE.BoxGeometry(0.18, 0.07, 1.4), line, false); d.position.set(x, 0.05, z); scene.add(d) }
    })
    ROADS_Z.forEach((z) => {
      const r = mesh(new THREE.BoxGeometry(80, 0.06, 3.2), road, false); r.position.set(0, 0.031, z); scene.add(r)
      for (let x = -38; x < 40; x += 3) { const d = mesh(new THREE.BoxGeometry(1.4, 0.07, 0.18), line, false); d.position.set(x, 0.051, z); scene.add(d) }
    })

    // Arbres et petites maisons de quartier
    const tree = (x, z, s = 1) => {
      const g = new THREE.Group()
      const trunk = box(0.35 * s, 1.2 * s, 0.35 * s, '#8a5a35'); trunk.position.y = 0.6 * s; g.add(trunk)
      const top = mesh(new THREE.IcosahedronGeometry(1.1 * s, 0), mat(['#5f9e4f', '#4f8c45', '#77ad5a'][Math.abs(Math.round(x * 7 + z * 3)) % 3]))
      top.position.y = 1.9 * s; g.add(top)
      g.position.set(x, 0, z)
      scene.add(g)
    }
    const roofed = (x, z, w, d, h, wall, roof, face = 1) => {
      const g = new THREE.Group()
      const body = box(w, h, d, wall); body.position.y = h / 2; g.add(body)
      const r = mesh(new THREE.ConeGeometry(Math.max(w, d) * 0.78, h * 0.55, 4), mat(roof))
      r.rotation.y = Math.PI / 4; r.scale.set(w / Math.max(w, d), 1, d / Math.max(w, d)); r.position.y = h + h * 0.27; g.add(r)
      const door = box(0.9, 1.5, 0.1, '#6b4a33'); door.position.set(0, 0.75, (d / 2 + 0.03) * face); g.add(door)
      ;[-1, 1].forEach((sx) => { const win = box(0.8, 0.7, 0.1, '#bfe3f2'); win.position.set(sx * w * 0.3, h * 0.62, (d / 2 + 0.03) * face); g.add(win) })
      g.position.set(x, 0, z)
      scene.add(g)
      return g
    }
    const flat = (x, z, w, d, h, wall) => { const b = box(w, h, d, wall); b.position.set(x, h / 2, z); scene.add(b); return b }

    // Décor : bâtiments en arrière-plan et quartiers
    ;[[-21, -8, 5, 6, 5, '#e7b07a'], [21, -8, 5, 7, 6, '#d98f6a'], [-21, 8, 6, 5, 4, '#f0c987'], [21, 8, 5, 5, 7, '#c9876b'],
      [-21, -24, 6, 5, 6, '#e3a26f'], [21, -24, 6, 6, 4, '#efc38c'], [-21, 24, 5, 5, 5, '#d99872'], [21, 24, 6, 5, 6, '#e8b886'],
      [-7, -24, 8, 5, 5, '#e9be8c'], [7, -24, 7, 5, 7, '#d4906f'], [-7, 24, 7, 5, 4, '#efc38c'], [7, 24, 8, 5, 5, '#dca27a'],
    ].forEach(([x, z, w, d, h, c]) => flat(x, z, w, d, h, c))
    ;[[-3, -9], [3, -4], [11, -5], [-3, 11], [3, 6], [11, 12], [-11, -13], [3, -13], [-3, 13], [11, -3]].forEach(([x, z]) => tree(x, z, 0.9))

    // Lieux de l'histoire
    const P = {
      entrepot: new THREE.Vector3(-7, 0, -9),
      vendeur: new THREE.Vector3(7, 0, 11),
      client1: new THREE.Vector3(7, 0, -11),
      client2: new THREE.Vector3(-7, 0, 11),
      client3: new THREE.Vector3(7, 0, 3.6),
    }
    // Entrepôt : grand hangar ouvert vers la route, étagères et cartons visibles
    const ent = new THREE.Group()
    const wallC = '#f7f4ee'
    const back = box(10, 5, 0.4, wallC); back.position.set(0, 2.5, -3.8); ent.add(back)
    ;[-1, 1].forEach((sx) => { const side = box(0.4, 5, 8, wallC); side.position.set(sx * 4.8, 2.5, 0); ent.add(side) })
    // Toit en coupe : seulement le cadre, pour voir les étagères
    ;[[0, 5.15, -4, 10.6, 0.45, 0.6], [-5, 5.15, 0, 0.6, 0.45, 8.6], [5, 5.15, 0, 0.6, 0.45, 8.6]]
      .forEach(([x, y, z, w, h, d]) => { const b = box(w, h, d, '#f27a1a'); b.position.set(x, y, z); ent.add(b) })
    const sign = box(5, 1.1, 0.3, '#f27a1a'); sign.position.set(0, 5.95, -3.8); ent.add(sign)
    const floor = box(9.6, 0.12, 7.6, '#d9d4c9'); floor.position.set(0, 0.06, 0); ent.add(floor)
    const shelves = []
    ;[-2.8, 0, 2.8].forEach((sx) => {
      const g = new THREE.Group()
      ;[0.15, 1.35, 2.55].forEach((y) => { const p = box(2.2, 0.12, 1.4, '#7c8794'); p.position.y = y; g.add(p) })
      ;[-1, 1].forEach((a) => [-1, 1].forEach((b) => { const post = box(0.12, 3.2, 0.12, '#59626d'); post.position.set(a * 1.05, 1.6, b * 0.65); g.add(post) }))
      g.position.set(sx, 0, -2.2)
      ent.add(g)
      shelves.push(g)
    })
    ent.position.copy(P.entrepot)
    scene.add(ent)
    // Emplacements des cartons sur les étagères (coordonnées monde)
    const slots = []
    ;[-2.8, 0, 2.8].forEach((sx) => [0.6, 1.8, 3.0].forEach((y) => [-0.5, 0.5].forEach((dx) =>
      slots.push(new THREE.Vector3(P.entrepot.x + sx + dx, y, P.entrepot.z - 2.2)))))

    const vend = roofed(P.vendeur.x, P.vendeur.z, 5, 4, 3.2, '#ffd6e0', '#2f9e5b', 1)
    const awning = box(4.4, 0.2, 1.2, '#2f9e5b'); awning.position.set(0, 2.4, 2.4); vend.add(awning)
    roofed(P.client1.x, P.client1.z, 4.2, 3.6, 2.8, '#cfe8ff', '#3b6fb6', -1)
    roofed(P.client2.x, P.client2.z, 4.2, 3.6, 2.8, '#fff0b8', '#b6563b', 1)
    roofed(P.client3.x, P.client3.z, 3.6, 3, 2.6, '#e2f3d6', '#7a5bb6', -1)

    // Carton : boîte kraft avec bande adhésive
    const cartonGeo = new THREE.BoxGeometry(0.88, 0.75, 0.88)
    const kraft = mat('#c8955c')
    const tapeGeo = new THREE.BoxGeometry(0.9, 0.77, 0.16)
    const tape = mat('#e7c48f')
    const carton = () => {
      const g = new THREE.Group()
      g.add(mesh(cartonGeo, kraft))
      g.add(mesh(tapeGeo, tape))
      scene.add(g)
      return g
    }
    // Les cartons rangés à la fin (et l'état de départ : tous dans la boutique)
    const cartons = slots.map(() => carton())

    // Moto avec son livreur et son top-case
    const moto = (vest = '#2f9e5b') => {
      const g = new THREE.Group()
      const wheelGeo = new THREE.CylinderGeometry(0.42, 0.42, 0.22, 14)
      ;[-0.8, 0.8].forEach((z) => { const w = mesh(wheelGeo, mat('#24262b')); w.rotation.z = Math.PI / 2; w.position.set(0, 0.42, z); g.add(w) })
      const body = box(0.5, 0.45, 1.5, '#d8342c'); body.position.set(0, 0.75, 0); g.add(body)
      const front = box(0.5, 0.8, 0.25, '#d8342c'); front.position.set(0, 1.0, 0.75); g.add(front)
      const bar = box(0.9, 0.08, 0.08, '#24262b'); bar.position.set(0, 1.45, 0.72); g.add(bar)
      const rider = mesh(new THREE.CapsuleGeometry(0.3, 0.6, 4, 10), mat(vest)); rider.position.set(0, 1.55, -0.05); rider.rotation.x = 0.25; g.add(rider)
      const head = mesh(new THREE.SphereGeometry(0.28, 14, 10), mat('#6b4a33')); head.position.set(0, 2.2, 0.05); g.add(head)
      const helmet = mesh(new THREE.SphereGeometry(0.32, 14, 10, 0, Math.PI * 2, 0, Math.PI * 0.55), mat('#f7f4ee')); helmet.position.set(0, 2.24, 0.03); g.add(helmet)
      const topcase = box(0.7, 0.55, 0.6, vest); topcase.position.set(0, 1.25, -0.75); g.add(topcase)
      g.scale.setScalar(1.9)
      scene.add(g)
      return g
    }

    // Trajet : segments le long des routes, tracé progressivement en ruban
    const route = (pts, lane = 0) => {
      const path = new THREE.CurvePath()
      const v = pts.map(([x, z]) => new THREE.Vector3(x, 0.25, z))
      // décalage de voie (gauche du sens de marche) pour que les trajets ne se cachent pas
      const off = v.map((p, i) => {
        const a = v[Math.max(0, i - 1)], b = v[Math.min(v.length - 1, i + 1)]
        const d = new THREE.Vector3().subVectors(b, a).setY(0).normalize()
        return p.clone().add(new THREE.Vector3(-d.z, 0, d.x).multiplyScalar(lane))
      })
      for (let i = 0; i < off.length - 1; i++) path.add(new THREE.LineCurve3(off[i], off[i + 1]))
      return path
    }
    const trail = (path, color) => {
      const segs = 400
      const geo = new THREE.TubeGeometry(path, segs, 0.45, 6, false)
      const m = mesh(geo, new THREE.MeshStandardMaterial({ color, roughness: 0.5, emissive: color, emissiveIntensity: 0.35 }), false)
      geo.setDrawRange(0, 0)
      scene.add(m)
      return { mesh: m, set: (k) => geo.setDrawRange(0, Math.floor(clamp(k) * segs) * 6 * 6) }
    }
    const placeOn = (obj, path, u) => {
      u = clamp(u, 0, 0.9999)
      const p = path.getPointAt(u)
      const t = path.getTangentAt(u)
      obj.position.set(p.x, 0, p.z)
      obj.rotation.y = Math.atan2(t.x, t.z)
    }

    const clamp = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x))
    const smooth = (x) => { x = clamp(x); return x * x * (3 - 2 * x) }
    const prog = (t, a, b) => clamp((t - a) / (b - a))
    const lerp = (a, b, k) => a + (b - a) * k

    // Caméra : vue plongeante de maquette, cadrée selon le format
    const aspect = { v: 1080 / 1920, f: 1080 / 1350, w: 1920 / 1080 }[fmt]
    const camera = new THREE.PerspectiveCamera(fmt === 'w' ? 30 : fmt === 'f' ? 36 : 46, aspect, 1, 400)
    const look = new THREE.Vector3()
    const camAt = (target, dist, yaw = 0.35, pitch = 0.95) => {
      camera.position.set(target.x + Math.sin(yaw) * Math.cos(pitch) * dist, target.y + Math.sin(pitch) * dist, target.z + Math.cos(yaw) * Math.cos(pitch) * dist)
      look.copy(target)
      camera.lookAt(look)
    }
    const zoomFmt = fmt === 'w' ? 1.0 : fmt === 'f' ? 1.05 : 1.15

    // Étiquettes à l'écran (projetées depuis la 3D) : { text, color, at: Vector3, k }
    const labels = []
    const tag = (text, color, at, k) => labels.push({ text, color, at, k })

    // Tous les objets mobiles, remis à zéro à chaque image
    const motos = [moto('#2f9e5b'), moto('#f27a1a'), moto('#3b6fb6')]
    const stockState = (n) => {
      // n cartons rangés sur les étagères, les autres cachés
      cartons.forEach((c, i) => { c.visible = i < n; c.scale.setScalar(1); if (i < n) { c.position.copy(slots[i]); c.rotation.set(0, 0, 0) } })
    }
    const reset = () => {
      labels.length = 0
      motos.forEach((m) => { m.visible = false })
      Object.values(trails).forEach((t) => { t.mesh.visible = false; t.set(0) })
      stockState(0)
      hideExtras()
    }

    // Les trois trajets d'une livraison sans stock : ramassage, livraison, retour
    const R = {
      ramassage: route([[-7, -4.5], [-7, 0], [0, 0], [0, 16], [7, 16], [7, 13.6]], 0.55),
      livraison: route([[7, 13.6], [7, 16], [14, 16], [14, -16], [7, -16], [7, -13.4]], 0.55),
      retour: route([[7, -13.4], [7, -16], [0, -16], [0, 16], [7, 16], [7, 13.6]], -0.55),
      // Depuis l'entrepôt, le matin : directement chez les clients
      direct1: route([[-7, -4.5], [-7, 0], [0, 0], [0, -16], [7, -16], [7, -13.4]], 0.55),
      direct2: route([[-7, -4.5], [-7, 0], [-14, 0], [-14, 16], [-7, 16], [-7, 13.6]], 0.55),
      direct3: route([[-7, -4.5], [-7, 0], [7, 0], [7, 1.4]], -0.55),
    }
    const trails = {
      ramassage: trail(R.ramassage, '#f2a516'),
      livraison: trail(R.livraison, '#2fbf6b'),
      retour: trail(R.retour, '#e0483a'),
      direct1: trail(R.direct1, '#2fbf6b'),
      direct2: trail(R.direct2, '#2fbf6b'),
      direct3: trail(R.direct3, '#2fbf6b'),
    }
    const ride = (mi, name, k, label, color) => {
      if (k <= 0) return
      const m = motos[mi]
      m.visible = true
      trails[name].mesh.visible = true
      trails[name].set(k)
      placeOn(m, R[name], k)
      if (label) tag(label, color, m.position.clone().add(new THREE.Vector3(0, 4.2, 0)), clamp(k * 8) * (1 - smooth(prog(k, 0.96, 1))))
    }


    // ——— Accessoires des autres temps ———
    // Entrepôt qui ferme : rideau qui descend, couleurs qui grisent
    const entMats = []
    ent.traverse((o) => { if (o.material) entMats.push([o.material, o.material.color.clone()]) })
    const grey = new THREE.Color('#8f9196')
    const setGrey = (k) => entMats.forEach(([m, c]) => m.color.copy(c).lerp(grey, k))
    const shutterGeo = new THREE.BoxGeometry(9.4, 5, 0.25); shutterGeo.translate(0, -2.5, 0)
    const shutter = mesh(shutterGeo, mat('#9aa0a8'))
    shutter.position.set(0, 5, 3.9); ent.add(shutter)
    // Cartons de plus (devant la boutique, dans les mains…)
    const extras = Array.from({ length: 10 }, () => carton())
    // Voitures pour l'embouteillage
    const cars = ['#3b6fb6', '#e7e2d6', '#d8342c', '#4f8c45', '#24262b', '#f2a516'].map((c) => {
      const g = new THREE.Group()
      const body = box(1.7, 0.8, 3.4, c); body.position.y = 0.6; g.add(body)
      const cab = box(1.5, 0.7, 1.8, '#bfe3f2'); cab.position.set(0, 1.35, -0.2); g.add(cab)
      ;[-1.1, 1.1].forEach((z) => [-0.85, 0.85].forEach((x) => { const w = mesh(new THREE.CylinderGeometry(0.35, 0.35, 0.2, 12), mat('#24262b')); w.rotation.z = Math.PI / 2; w.position.set(x, 0.35, z); g.add(w) }))
      scene.add(g)
      return g
    })
    // Pièces de monnaie
    const coinGeo = new THREE.CylinderGeometry(0.6, 0.6, 0.18, 20)
    const gold = mat('#f2c230', { metalness: 0.3, roughness: 0.4 })
    const coins = Array.from({ length: 14 }, () => { const c = mesh(coinGeo, gold); scene.add(c); return c })
    // Cœurs (« j'aime ») : petites images toujours face à la caméra
    const heartTex = (() => {
      const c = document.createElement('canvas'); c.width = c.height = 128
      const x = c.getContext('2d')
      x.fillStyle = '#ff4d6d'
      x.beginPath(); x.moveTo(64, 112)
      x.bezierCurveTo(10, 72, 8, 34, 36, 22); x.bezierCurveTo(52, 16, 62, 26, 64, 38)
      x.bezierCurveTo(66, 26, 76, 16, 92, 22); x.bezierCurveTo(120, 34, 118, 72, 64, 112); x.fill()
      return new THREE.CanvasTexture(c)
    })()
    const hearts = Array.from({ length: 12 }, () => { const sp = new THREE.Sprite(new THREE.SpriteMaterial({ map: heartTex, transparent: true })); scene.add(sp); return sp })
    // Ondes du téléphone qui sonne
    const rings = Array.from({ length: 3 }, () => { const r = mesh(new THREE.TorusGeometry(1, 0.09, 8, 40), new THREE.MeshStandardMaterial({ color: '#e0483a', emissive: '#e0483a', emissiveIntensity: 0.5, transparent: true }), false); r.rotation.x = Math.PI / 2; scene.add(r); return r })
    // Lien entre le vendeur et l'entrepôt (cassé, puis réparé)
    const barGeo = new THREE.CylinderGeometry(0.5, 0.5, 1, 12); barGeo.translate(0, 0.5, 0); barGeo.rotateX(Math.PI / 2)
    const links = ['#e0483a', '#e0483a', '#2fbf6b'].map((c) => { const b = mesh(barGeo, new THREE.MeshStandardMaterial({ color: c, emissive: c, emissiveIntensity: 0.35 }), false); scene.add(b); return b })
    const setBar = (b, p1, p2) => { b.visible = true; b.position.copy(p1); b.lookAt(p2); b.scale.set(1, 1, p1.distanceTo(p2)) }
    const linkA = P.vendeur.clone().setY(4.2), linkB = P.entrepot.clone().setY(6.2)
    // Grand téléphone des pubs, à côté de la boutique
    const phone = new THREE.Group()
    const ph = box(3.2, 6, 0.45, '#1f2430'); ph.position.y = 3.2; phone.add(ph)
    const screen = mesh(new THREE.PlaneGeometry(2.8, 5.2), new THREE.MeshStandardMaterial({ color: '#1877f2', emissive: '#1877f2', emissiveIntensity: 0.45 }), false)
    screen.position.set(0, 3.2, 0.24); phone.add(screen)
    ;[[0, 4.9, 2.2, 0.35], [0, 3.6, 2.2, 1.6], [-0.4, 2.3, 1.4, 0.3], [-0.4, 1.8, 1.4, 0.3]].forEach(([x, y, w, h]) => { const b = mesh(new THREE.PlaneGeometry(w, h), new THREE.MeshBasicMaterial({ color: '#ffffff' }), false); b.position.set(x, y, 0.25); phone.add(b) })
    phone.position.set(11.2, 0, 7.6); phone.rotation.y = -0.35
    scene.add(phone)
    // Balance : coût de la pub contre ce qu'elle rapporte
    const bal = new THREE.Group()
    const foot = box(2.4, 0.3, 1.6, '#59626d'); foot.position.y = 0.15; bal.add(foot)
    const post = box(0.35, 4.2, 0.35, '#7c8794'); post.position.y = 2.25; bal.add(post)
    const beam = new THREE.Group(); beam.position.y = 4.4; bal.add(beam)
    const beamBar = box(7, 0.25, 0.3, '#f27a1a'); beam.add(beamBar)
    const pans = [-1, 1].map((sx) => { const g = new THREE.Group(); const pan = mesh(new THREE.CylinderGeometry(1.3, 1.1, 0.18, 20), mat('#cfd5dc')); g.add(pan); bal.add(g); return { g, sx } })
    const balAt = new THREE.Vector3(-7, 0, 4.5)
    bal.position.copy(balAt)
    scene.add(bal)
    const setBalance = (tilt) => {
      beam.rotation.z = tilt
      pans.forEach(({ g, sx }) => g.position.set(sx * 3.4 * Math.cos(tilt), 4.4 + sx * 3.4 * Math.sin(tilt) - 1.6, 0))
    }
    // Table d'emballage devant les étagères
    const table = box(3, 1, 1.4, '#a8794f'); table.position.set(P.entrepot.x + 1.5, 0.5, P.entrepot.z + 1.8); scene.add(table)
    const DAY = { bg: new THREE.Color('#e8d2ac'), sun: new THREE.Color('#fff1d6') }
    const DUSK = { bg: new THREE.Color('#c98a6a'), sun: new THREE.Color('#ff9a5c') }
    const setDusk = (k) => {
      scene.background.copy(DAY.bg).lerp(DUSK.bg, k); scene.fog.color.copy(scene.background)
      sun.color.copy(DAY.sun).lerp(DUSK.sun, k); sun.intensity = lerp(0.9, 0.55, k); hemi.intensity = lerp(0.65, 0.4, k)
    }
    const hideExtras = () => {
      setGrey(0); shutter.scale.y = 0.001; shutter.visible = false
      ;[...extras, ...cars, ...coins, ...hearts, ...rings, ...links].forEach((o) => { o.visible = false; o.scale.setScalar(1) })
      links.forEach((b) => b.scale.set(1, 1, 1))
      phone.visible = false; bal.visible = false
      setDusk(0)
    }
    const arc = (a, b, u, h) => { const p = a.clone().lerp(b, u); p.y += Math.sin(u * Math.PI) * h; return p }

    const beats = {
      // Vue d'ensemble : la maquette se pose, les lieux s'annoncent
      quartier(lt, dur) {
        reset()
        const k = smooth(prog(lt, 0, dur))
        camAt(new THREE.Vector3(0, 0, -2.5), lerp(50, 42, k) * zoomFmt, lerp(0.5, 0.3, k), 0.86)
        tag('Entrepôt', '#f27a1a', P.entrepot.clone().setY(7.5), smooth(prog(lt, 0.4, 0.8)))
        tag('Vendeur', '#2f9e5b', P.vendeur.clone().setY(5.5), smooth(prog(lt, 0.8, 1.2)))
        tag('Client', '#3b6fb6', P.client1.clone().setY(5), smooth(prog(lt, 1.2, 1.6)))
      },
      // Une livraison, c'est trois trajets
      trajets(lt, dur) {
        reset()
        const third = (dur - 0.6) / 3
        ride(0, 'ramassage', smooth(prog(lt, 0.2, 0.2 + third)), '1. Ramassage', '#f2a516')
        ride(0, 'livraison', smooth(prog(lt, 0.2 + third, 0.2 + 2 * third)), '2. Livraison', '#2fbf6b')
        ride(0, 'retour', smooth(prog(lt, 0.2 + 2 * third, 0.2 + 3 * third)), '3. Retour', '#e0483a')
        // la caméra suit la moto, de près
        const m0 = motos[0].visible ? motos[0].position : P.entrepot
        camAt(m0.clone().add(new THREE.Vector3(0, 0, -3)), 32 * zoomFmt, lerp(0.15, 0.45, smooth(prog(lt, 0, dur))), 0.84)
        tag('Client absent', '#e0483a', P.client1.clone().setY(5.4), smooth(prog(lt, 0.2 + 2 * third - 0.3, 0.2 + 2 * third + 0.1)) * (1 - smooth(prog(lt, dur - 0.8, dur - 0.3))))
      },
      // Le vendeur dépose son stock une fois : les cartons volent de la boutique aux étagères
      depot(lt, dur) {
        reset()
        const k = smooth(prog(lt, 0, dur))
        camAt(P.vendeur.clone().lerp(P.entrepot, smooth(prog(lt, 0.2, dur - 0.5))).setY(1), 30 * zoomFmt, lerp(0.45, 0.2, k), 0.84)
        const from = P.vendeur.clone().add(new THREE.Vector3(0, 1.2, 2.2))
        const n = slots.length
        const span = Math.max(0.8, dur - 1.6)
        cartons.forEach((c, i) => {
          const t0 = 0.3 + (i / n) * span
          const u = smooth(prog(lt, t0, t0 + 0.9))
          c.visible = u > 0
          if (!c.visible) return
          const p = from.clone().lerp(slots[i], u)
          p.y += Math.sin(u * Math.PI) * 9
          c.position.copy(p)
          c.rotation.set(u * Math.PI * 2, u * Math.PI, 0)
          c.scale.setScalar(1 + 0.9 * Math.sin(u * Math.PI))
          if (u >= 1) { c.position.copy(slots[i]); c.rotation.set(0, 0, 0); c.scale.setScalar(1) }
        })
        tag('Une seule fois', '#2f9e5b', P.vendeur.clone().setY(6), smooth(prog(lt, 0.2, 0.6)))
        tag('Stock à l’entrepôt', '#f27a1a', P.entrepot.clone().setY(8), smooth(prog(lt, dur - 1.4, dur - 1)))
      },
      // Le matin, tout part de l'entrepôt, directement chez les clients
      matin(lt, dur) {
        reset()
        stockState(slots.length - 3)
        const k = smooth(prog(lt, 0, dur))
        ride(0, 'direct1', smooth(prog(lt, 0.3, dur - 0.6)), null)
        ride(1, 'direct2', smooth(prog(lt, 0.6, dur - 0.4)), null)
        ride(2, 'direct3', smooth(prog(lt, 0.9, dur - 1.0)), null)
        camAt(P.entrepot.clone().lerp(motos[0].visible ? motos[0].position : P.entrepot, 0.65).add(new THREE.Vector3(0, 0, -2)), 36 * zoomFmt, lerp(-0.25, 0.1, k), 0.84)
        tag('Dès le matin', '#2fbf6b', P.entrepot.clone().setY(8), smooth(prog(lt, 0.3, 0.7)))
        ;[P.client1, P.client2, P.client3].forEach((p, i) => tag('Livré', '#2fbf6b', p.clone().setY(5), smooth(prog(lt, dur - 0.7 - [0.6, 0.4, 1.0][i] + 0.1, dur - 0.4 - [0.6, 0.4, 1.0][i] + 0.1))))
      },
      // Client absent : le colis revient sur l'étagère, sans trajet de plus
      etagere(lt, dur) {
        reset()
        const back = 8 // étagère du milieu, deuxième niveau : bien en vue
        stockState(slots.length)
        const k = smooth(prog(lt, 0, dur))
        const target = P.entrepot.clone().add(new THREE.Vector3(0.5, 1.6, -1.5))
        camAt(target, lerp(19, 15, k) * zoomFmt, lerp(0.35, 0.15, k), 0.38)
        const last = cartons[back]
        const u = smooth(prog(lt, 0.6, 1.8))
        last.visible = true
        const from = P.entrepot.clone().add(new THREE.Vector3(0, 0.6, 5))
        const p = from.clone().lerp(slots[back], u)
        p.y += Math.sin(u * Math.PI) * 2
        last.position.copy(p)
        last.rotation.set(0, (1 - u) * 1.2, 0)
        tag('Remis en stock', '#2f9e5b', slots[back].clone().add(new THREE.Vector3(0, 1.1, 0)), smooth(prog(lt, 1.6, 2.0)))
      },

      // ——— Stockage ———
      // La boutique du vendeur en ligne, quelques colis devant la porte
      boutique(lt, dur) {
        reset()
        const k = smooth(prog(lt, 0, dur))
        ;[[-1.2, 0], [0, 0], [1.2, 0], [-0.6, 1], [0.6, 1]].forEach(([dx, row], i) => {
          const c = extras[i]; c.visible = true; c.position.set(P.vendeur.x + dx, 0.38 + row * 0.75, P.vendeur.z + 3.4); c.rotation.set(0, 0.1 * i, 0)
        })
        camAt(P.vendeur.clone().add(new THREE.Vector3(0, 1.5, 1)), lerp(24, 18, k) * zoomFmt, lerp(-0.5, 0.2, k), 0.55)
        tag('Vendeur en ligne', '#2f9e5b', P.vendeur.clone().setY(6.5), smooth(prog(lt, 0.5, 0.9)))
      },
      // Pour le livreur : carburant et temps, pour un ou deux colis
      carburant(lt, dur) {
        reset()
        const k = smooth(prog(lt, 0.1, dur - 0.2))
        ride(0, 'ramassage', k, null)
        const m = motos[0].visible ? motos[0].position : P.entrepot
        camAt(m.clone().add(new THREE.Vector3(0, 0, -3)), 30 * zoomFmt, lerp(0.1, 0.4, k), 0.84)
        tag(`Carburant ${Math.round(100 - 45 * k)} %`, '#e0483a', m.clone().add(new THREE.Vector3(0, 5.4, 0)), smooth(prog(lt, 0.3, 0.6)))
        tag(`Temps : ${Math.round(5 + 40 * k)} min`, '#59626d', m.clone().add(new THREE.Vector3(0, 3.9, 0)), smooth(prog(lt, 0.6, 0.9)))
      },
      // Client injoignable : on appelle, personne ne répond
      injoignable(lt, dur) {
        reset()
        ride(0, 'livraison', 1, null)
        trails.livraison.mesh.visible = false
        rings.forEach((r, i) => {
          const u = ((lt * 0.8 + i / 3) % 1)
          r.visible = lt > 0.3
          r.position.set(P.client1.x, 4.6 + u * 1.5, P.client1.z)
          r.scale.setScalar(0.6 + u * 2.4)
          r.material.opacity = 1 - u
        })
        camAt(P.client1.clone().add(new THREE.Vector3(0, 1.5, -1)), lerp(30, 26, smooth(prog(lt, 0, dur))) * zoomFmt, Math.PI + 0.3, 0.82)
        tag('Appel… pas de réponse', '#e0483a', P.client1.clone().setY(8), smooth(prog(lt, 0.5, 0.9)))
      },
      // Le colis revient : un retour que personne ne paie
      retour(lt, dur) {
        reset()
        const k = smooth(prog(lt, 0.1, dur - 0.2))
        ride(0, 'retour', k, null)
        const m = motos[0].visible ? motos[0].position : P.client1
        camAt(m.clone().add(new THREE.Vector3(0, 0, -3)), 30 * zoomFmt, lerp(0.3, 0.1, k), 0.84)
        tag('Retour non payé', '#e0483a', m.clone().add(new THREE.Vector3(0, 4.4, 0)), smooth(prog(lt, 0.3, 0.6)))
      },
      // Chacun de son côté : le lien entre le vendeur et l'entrepôt se casse
      separes(lt, dur) {
        reset()
        stockState(4)
        const g = smooth(prog(lt, 0.6, dur - 0.4))
        const mid = linkA.clone().lerp(linkB, 0.5)
        setBar(links[0], linkA, linkA.clone().lerp(mid, 1 - 0.75 * g))
        setBar(links[1], linkB, linkB.clone().lerp(mid, 1 - 0.75 * g))
        camAt(new THREE.Vector3(0, 0, -1), lerp(46, 52, smooth(prog(lt, 0, dur))) * zoomFmt, 0.25, 0.86)
        tag('Vendeur', '#2f9e5b', P.vendeur.clone().setY(6.4), smooth(prog(lt, 0.2, 0.5)))
        tag('Livreur', '#f27a1a', P.entrepot.clone().setY(8.2), smooth(prog(lt, 0.2, 0.5)))
      },
      // Et parfois, l'entreprise ferme : rideau baissé, tout devient gris
      ferme(lt, dur) {
        reset()
        stockState(3)
        const k = smooth(prog(lt, 0.4, Math.min(dur - 0.3, 2.4)))
        shutter.visible = true; shutter.scale.y = Math.max(0.001, k)
        setGrey(k * 0.85)
        setDusk(k * 0.5)
        camAt(P.entrepot.clone().add(new THREE.Vector3(0, 1, 1)), lerp(34, 30, smooth(prog(lt, 0, dur))) * zoomFmt, 0.3, 0.72)
        tag('Fermé', '#59626d', P.entrepot.clone().setY(8.6), smooth(prog(lt, Math.min(dur - 0.6, 2.2), Math.min(dur - 0.3, 2.6))))
      },
      // Plus de ramassage : la commande est préparée sur place
      prepa(lt, dur) {
        reset()
        stockState(slots.length)
        ;[5, 11].forEach((si, i) => {
          const u = smooth(prog(lt, 0.4 + i * 0.9, 1.3 + i * 0.9))
          const c = cartons[si]
          const to = new THREE.Vector3(table.position.x - 0.7 + i * 1.3, 1.38, table.position.z)
          c.position.copy(arc(slots[si], to, u, 1.5))
        })
        camAt(P.entrepot.clone().add(new THREE.Vector3(0.8, 1.6, 0)), lerp(21, 17, smooth(prog(lt, 0, dur))) * zoomFmt, lerp(0.45, 0.25, smooth(prog(lt, 0, dur))), 0.5)
        tag('Préparé sur place', '#2f9e5b', table.position.clone().add(new THREE.Vector3(0, 2.6, 0)), smooth(prog(lt, 1.0, 1.4)))
      },
      // … et la commande part tout de suite
      depart(lt, dur) {
        reset()
        stockState(slots.length - 1)
        const k = smooth(prog(lt, 0.2, dur - 0.1))
        ride(0, 'direct3', k, null)
        const m = motos[0].visible ? motos[0].position : P.entrepot
        camAt(m.clone().add(new THREE.Vector3(0, 0, -3)), 28 * zoomFmt, lerp(0.4, 0.1, k), 0.8)
        tag('Parti tout de suite', '#2fbf6b', m.clone().add(new THREE.Vector3(0, 4.4, 0)), smooth(prog(lt, 0.3, 0.6)))
      },
      // Vous arrêtez ? Le stock revient à la boutique
      recup(lt, dur) {
        reset()
        const n = 8
        const to = P.vendeur.clone().add(new THREE.Vector3(0, 0.4, 3.4))
        const span = Math.max(0.8, dur - 1.4)
        for (let i = 0; i < n; i++) {
          const u = smooth(prog(lt, 0.2 + (i / n) * span, 1.0 + (i / n) * span))
          const c = cartons[i]
          c.visible = true
          c.position.copy(arc(slots[i], to.clone().add(new THREE.Vector3((i % 4) * 1 - 1.5, Math.floor(i / 4) * 0.75, 0)), u, 9))
          c.scale.setScalar(1 + 0.9 * Math.sin(u * Math.PI))
        }
        camAt(P.entrepot.clone().lerp(P.vendeur, smooth(prog(lt, 0.2, dur - 0.4))).setY(1), 30 * zoomFmt, lerp(0.2, 0.45, smooth(prog(lt, 0, dur))), 0.84)
        tag('Votre stock vous revient', '#2f9e5b', P.vendeur.clone().setY(6.6), smooth(prog(lt, dur - 1.2, dur - 0.8)))
      },

      // ——— Marchands ———
      // Des pubs : des « j'aime », des messages… mais peu de colis
      pub(lt, dur) {
        reset()
        phone.visible = true
        hearts.forEach((h, i) => {
          const u = ((lt * 0.45 + i / hearts.length) % 1)
          h.visible = lt > 0.2
          h.position.set(phone.position.x + Math.sin(i * 2.3) * 2.2 + Math.sin(lt * 2 + i) * 0.3, 6.5 + u * 7, phone.position.z + Math.cos(i * 1.7) * 1.2)
          h.scale.setScalar(1.1 + 0.6 * Math.sin(i))
          h.material.opacity = Math.min(1, (1 - u) * 2.5)
        })
        camAt(phone.position.clone().add(new THREE.Vector3(-2, 4, 0)), lerp(30, 25, smooth(prog(lt, 0, dur))) * zoomFmt, lerp(-0.2, 0.15, smooth(prog(lt, 0, dur))), 0.42)
        tag('128 j’aime', '#ff4d6d', phone.position.clone().add(new THREE.Vector3(-3.4, 7.5, 0)), smooth(prog(lt, 0.4, 0.8)))
        tag('0 commande ?', '#59626d', P.vendeur.clone().setY(5.2), smooth(prog(lt, 1.2, 1.6)))
      },
      // Emballer, appeler, attendre le livreur… les colis s'empilent
      attente(lt, dur) {
        reset()
        const n = Math.min(10, Math.floor(1 + lt * 1.6))
        for (let i = 0; i < n; i++) {
          const c = extras[i]; c.visible = true
          c.position.set(P.vendeur.x - 1.6 + (i % 4) * 1.05, 0.38 + Math.floor(i / 4) * 0.76, P.vendeur.z + 3.4)
          c.rotation.set(0, Math.sin(i * 3) * 0.15, 0)
        }
        camAt(P.vendeur.clone().add(new THREE.Vector3(0, 1.5, 1.5)), lerp(20, 17, smooth(prog(lt, 0, dur))) * zoomFmt, lerp(0.35, 0.1, smooth(prog(lt, 0, dur))), 0.5)
        tag(`Le livreur ? ${Math.min(13, 9 + Math.floor(lt))} h`, '#e0483a', P.vendeur.clone().setY(6.5), smooth(prog(lt, 0.3, 0.7)))
      },
      // Demandez à chaque client comment il vous a trouvés
      question(lt, dur) {
        reset()
        ;[[P.client2, 'Sur Facebook'], [P.client3, 'Par une amie'], [P.client1, 'Sur WhatsApp']].forEach(([p, t], i) =>
          tag(t, ['#1877f2', '#7a5bb6', '#2fbf6b'][i], p.clone().setY(5.6), smooth(prog(lt, 0.3 + i * 0.6, 0.7 + i * 0.6))))
        camAt(new THREE.Vector3(0, 0, -1), lerp(48, 44, smooth(prog(lt, 0, dur))) * zoomFmt, lerp(0.15, 0.3, smooth(prog(lt, 0, dur))), 0.86)
      },
      // Ce que la pub coûte, ce qu'elle rapporte : la balance penche
      balance(lt, dur) {
        reset()
        bal.visible = true
        const kc = smooth(prog(lt, 0.3, 1.3)), ks = smooth(prog(lt, 1.2, dur - 0.5))
        const tilt = lerp(0, 0.18, kc) - 0.36 * ks
        setBalance(tilt)
        const L = pans[0].g.position.clone().add(balAt), Rp = pans[1].g.position.clone().add(balAt)
        coins.slice(0, 5).forEach((c, i) => { const u = smooth(prog(lt, 0.3 + i * 0.15, 0.7 + i * 0.15)); c.visible = u > 0; c.position.copy(L).add(new THREE.Vector3(0, 0.2 + i * 0.15 + (1 - u) * 5, 0)) })
        extras.slice(0, 5).forEach((c, i) => { const u = smooth(prog(lt, 1.2 + i * 0.25, 1.6 + i * 0.25)); c.visible = u > 0; c.position.copy(Rp).add(new THREE.Vector3((i % 2) * 0.9 - 0.45, 0.5 + Math.floor(i / 2) * 0.76 + (1 - u) * 5, 0)); c.rotation.set(0, 0, tilt) })
        camAt(balAt.clone().add(new THREE.Vector3(0, 3.2, 0)), 21 * zoomFmt, Math.PI + lerp(-0.15, 0.15, smooth(prog(lt, 0, dur))), 0.3)
        tag('Coût de la pub', '#e0483a', L.clone().add(new THREE.Vector3(0, 3.2, 0)), smooth(prog(lt, 0.4, 0.8)))
        tag('Ce qu’elle rapporte', '#2fbf6b', Rp.clone().add(new THREE.Vector3(0, 3.6, 0)), smooth(prog(lt, 1.3, 1.7)))
      },
      // Vous vendez, il livre : arrivée chez le client
      livre(lt, dur) {
        reset()
        stockState(slots.length - 2)
        const k = smooth(prog(lt, 0, dur - 0.5))
        ride(0, 'direct2', lerp(0.55, 1, k), null)
        const m = motos[0].position
        camAt(m.clone().add(new THREE.Vector3(0, 0, -3)), 26 * zoomFmt, lerp(-0.3, -0.1, k), 0.8)
        tag('Livré', '#2fbf6b', P.client2.clone().setY(5.6), smooth(prog(lt, dur - 0.9, dur - 0.5)))
      },
      // Des clients servis plus vite : tout le quartier est livré
      livres(lt, dur) {
        reset()
        stockState(slots.length - 3)
        ride(0, 'direct1', 1, null); ride(1, 'direct2', 1, null); ride(2, 'direct3', 1, null)
        camAt(new THREE.Vector3(0, 0, -1), lerp(40, 46, smooth(prog(lt, 0, dur))) * zoomFmt, lerp(0.35, 0.15, smooth(prog(lt, 0, dur))), 0.86)
        ;[P.client1, P.client2, P.client3].forEach((p, i) => tag('Livré', '#2fbf6b', p.clone().setY(5.4), smooth(prog(lt, 0.2 + i * 0.3, 0.5 + i * 0.3))))
      },

      // ——— Entreprises ———
      // Il est onze heures : les motos coincées dans les embouteillages
      bouchon(lt, dur) {
        reset()
        const base = -11
        cars.forEach((c, i) => { c.visible = true; c.position.set(base + i * 4.4 + Math.sin(lt * 1.3 + i) * 0.12 + lt * 0.15, 0, i % 2 ? -0.8 : 0.8); c.rotation.y = Math.PI / 2 })
        motos.forEach((m, i) => { m.visible = true; m.position.set(base + 2.2 + i * 6.6 + lt * 0.15, 0, i % 2 ? 0.8 : -0.8); m.rotation.y = Math.PI / 2 })
        camAt(new THREE.Vector3(1 + lt * 0.3, 1, 0), lerp(26, 22, smooth(prog(lt, 0, dur))) * zoomFmt, lerp(0.7, 0.45, smooth(prog(lt, 0, dur))), 0.55)
        tag('11 h 00', '#24262b', new THREE.Vector3(3, 7.5, 0), smooth(prog(lt, 0.2, 0.6)))
        tag('0 colis livré', '#e0483a', motos[1].position.clone().add(new THREE.Vector3(0, 4.8, 0)), smooth(prog(lt, 1.2, 1.6)))
      },
      // Ramassage et retour : personne ne les paie
      impayes(lt, dur) {
        reset()
        ;['ramassage', 'livraison', 'retour'].forEach((n) => { trails[n].mesh.visible = true; trails[n].set(1) })
        camAt(new THREE.Vector3(3, 0, -2), lerp(50, 46, smooth(prog(lt, 0, dur))) * zoomFmt, 0.3, 0.9)
        tag('Ramassage : non payé', '#e0483a', R.ramassage.getPointAt(0.45).setY(3), smooth(prog(lt, 0.3, 0.7)))
        tag('Livraison : payée', '#2fbf6b', R.livraison.getPointAt(0.5).setY(3), smooth(prog(lt, 0.7, 1.1)))
        tag('Retour : non payé', '#e0483a', R.retour.getPointAt(0.3).setY(3), smooth(prog(lt, 1.1, 1.5)))
      },
      // Des clients qui annulent pendant qu'on ramasse
      annule(lt, dur) {
        reset()
        ride(0, 'ramassage', smooth(prog(lt, 0, dur + 2)), null)
        camAt(new THREE.Vector3(1, 0, -1), lerp(44, 40, smooth(prog(lt, 0, dur))) * zoomFmt, 0.2, 0.86)
        ;[P.client1, P.client2, P.client3].forEach((p, i) => tag('Annulé', '#e0483a', p.clone().setY(5.4), smooth(prog(lt, 0.3 + i * 0.5, 0.6 + i * 0.5))))
      },
      // Au bout du jour, peu de colis livrés
      soir(lt, dur) {
        reset()
        stockState(0)
        setDusk(smooth(prog(lt, 0, 1.5)))
        motos.forEach((m, i) => { m.visible = true; m.position.set(P.entrepot.x - 2.5 + i * 2.5, 0, P.entrepot.z + 6); m.rotation.y = Math.PI })
        camAt(P.entrepot.clone().add(new THREE.Vector3(0, 1.5, 3)), lerp(28, 24, smooth(prog(lt, 0, dur))) * zoomFmt, 0.3, 0.6)
        tag('18 h : 2 colis livrés', '#24262b', P.entrepot.clone().setY(8.4), smooth(prog(lt, 0.6, 1.0)))
      },
      // « Client absent »… sans avoir appelé : la moto fait demi-tour
      fantome(lt, dur) {
        reset()
        const go = smooth(prog(lt, 0.1, dur * 0.55)), back = smooth(prog(lt, dur * 0.55, dur - 0.1))
        const u = lerp(0, 0.62, go) - 0.4 * back
        const m = motos[0]
        m.visible = true
        trails.direct1.mesh.visible = true; trails.direct1.set(0.62 * go)
        placeOn(m, R.direct1, Math.max(0.001, u))
        if (back > 0) m.rotation.y += Math.PI
        camAt(m.position.clone().add(new THREE.Vector3(0, 0, -3)), 30 * zoomFmt, 0.25, 0.84)
        tag('« Client absent »', '#e0483a', m.position.clone().add(new THREE.Vector3(0, 4.4, 0)), smooth(prog(lt, dur * 0.5, dur * 0.6)))
        tag('Aucun appel reçu', '#59626d', P.client1.clone().setY(5.6), smooth(prog(lt, dur * 0.6, dur * 0.7)))
      },
      // Un colis « rendu »… qui n'arrive jamais au dépôt
      perdu(lt, dur) {
        reset()
        stockState(slots.length - 1)
        const c = extras[0]
        const u = smooth(prog(lt, 0.3, dur - 0.3))
        const from = P.client1.clone().setY(0.4).add(new THREE.Vector3(0, 0, 3))
        const to = P.entrepot.clone().setY(0.4).add(new THREE.Vector3(0, 0, 3))
        c.visible = u < 0.62
        c.position.copy(arc(from, to, u, 4))
        c.scale.setScalar(Math.max(0.01, 1.7 * (1 - smooth(prog(u, 0.45, 0.62)))))
        c.rotation.set(0, u * 3, 0)
        camAt(c.position.clone().setY(0).add(new THREE.Vector3(0, 0, -2)), 26 * zoomFmt, 0.35, 0.8)
        tag('« Rendu »', '#f2a516', P.client1.clone().setY(5.4), smooth(prog(lt, 0.2, 0.5)))
        tag('Jamais arrivé', '#e0483a', P.entrepot.clone().setY(8.4), smooth(prog(lt, dur - 0.9, dur - 0.5)))
      },
      // De l'argent encaissé qui ne revient pas
      argent(lt, dur) {
        reset()
        const m = motos[0]; m.visible = true
        const mp = P.client2.clone().add(new THREE.Vector3(0, 0, 4.6))
        m.position.copy(mp); m.rotation.y = -Math.PI / 2
        coins.slice(0, 6).forEach((c, i) => {
          const u1 = smooth(prog(lt, 0.3 + i * 0.12, 0.9 + i * 0.12))
          const u2 = smooth(prog(lt, 1.6 + i * 0.08, dur - 0.2))
          c.visible = u1 > 0
          const a = P.client2.clone().setY(2).add(new THREE.Vector3(0, 0, 2))
          const b = mp.clone().setY(3.2)
          const lost = b.clone().add(new THREE.Vector3(-3 - i * 0.6, 6 + i * 0.5, -4))
          c.position.copy(u2 > 0 ? arc(b, lost, u2, 2) : arc(a, b, u1, 2))
          c.rotation.set(lt * 3 + i, 0, lt * 2)
        })
        camAt(mp.clone().add(new THREE.Vector3(-1.5, 3, -2)), 27 * zoomFmt, -0.35, 0.7)
        tag('Encaissé', '#2fbf6b', mp.clone().setY(5.2), smooth(prog(lt, 0.8, 1.2)))
        tag('Jamais versé', '#e0483a', mp.clone().add(new THREE.Vector3(-4, 8, -4)), smooth(prog(lt, dur - 1.2, dur - 0.8)))
      },
      // Vos vendeurs restent avec vous : le lien tient
      fideles(lt, dur) {
        reset()
        stockState(slots.length)
        const g = smooth(prog(lt, 0.2, 1.2))
        setBar(links[2], linkA, linkA.clone().lerp(linkB, Math.max(0.01, g)))
        camAt(new THREE.Vector3(0, 0, -1), lerp(44, 40, smooth(prog(lt, 0, dur))) * zoomFmt, 0.3, 0.86)
        tag('Vendeur', '#2f9e5b', P.vendeur.clone().setY(6.4), smooth(prog(lt, 0.2, 0.5)))
        tag('Votre entrepôt', '#f27a1a', P.entrepot.clone().setY(8.2), smooth(prog(lt, 0.2, 0.5)))
      },
    }

    return { scene, camera, beats, labels }
  }
})()
