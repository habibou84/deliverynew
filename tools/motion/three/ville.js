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
    scene.add(new THREE.HemisphereLight('#fff6e8', '#b08a5c', 0.65))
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
    ;[[-3, -9], [3, -4], [11, -5], [-11, 5], [-3, 11], [3, 6], [11, 12], [-11, -13], [3, -13], [-3, 13], [11, -3]].forEach(([x, z]) => tree(x, z, 0.9))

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
    }

    return { scene, camera, beats, labels }
  }
})()
