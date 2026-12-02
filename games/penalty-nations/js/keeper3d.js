import * as THREE from 'three';
import { FBXLoader } from 'three/addons/loaders/FBXLoader.js';

export class Keeper3D {
  constructor(app, url, onReady) {
    this.app = app;
    this.url = url;
    this.onReady = onReady;
    this.ready = false;
    this.enabled = false;
    this.mixer = null;
    this.model = null;
    this.layoutData = null;
    this.clock = new THREE.Clock();

    this.scene = new THREE.Scene();
    this.camera = new THREE.OrthographicCamera(-180, 180, 320, -320, 0.1, 4000);
    this.camera.position.set(0, 0, 1200);
    this.camera.lookAt(0, 0, 0);

    this.renderer = new THREE.WebGLRenderer({
      alpha: true,
      antialias: true,
      powerPreference: 'low-power',
      premultipliedAlpha: false
    });
    this.renderer.setPixelRatio(Math.min(1.5, window.devicePixelRatio || 1));
    this.renderer.setClearColor(0x000000, 0);
    this.renderer.outputColorSpace = THREE.SRGBColorSpace;
    this.renderer.domElement.style.cssText =
      'position:absolute;left:0;top:0;width:100%;height:100%;pointer-events:none;z-index:2;background:transparent;';
    app.canvas.parentElement.appendChild(this.renderer.domElement);

    this.scene.add(new THREE.HemisphereLight(0xffffff, 0x687080, 2.0));
    const key = new THREE.DirectionalLight(0xffffff, 2.2);
    key.position.set(-2, 4, 6);
    this.scene.add(key);
    const fill = new THREE.DirectionalLight(0xffffff, 0.8);
    fill.position.set(3, 1, -4);
    this.scene.add(fill);

    new FBXLoader().load(
      url,
      (model) => {
        this.model = model;
        model.traverse((node) => {
          if (!node.isMesh) return;
          node.frustumCulled = false;
          if (node.material) {
            const mats = Array.isArray(node.material) ? node.material : [node.material];
            for (const material of mats) {
              material.transparent = material.transparent === true;
              material.needsUpdate = true;
            }
          }
        });

        const bounds = new THREE.Box3().setFromObject(model);
        const size = bounds.getSize(new THREE.Vector3());
        const center = bounds.getCenter(new THREE.Vector3());
        if (!Number.isFinite(size.y) || size.y <= 0) {
          console.error('[Hard goalkeeper] Invalid FBX model bounds', size);
          this.renderer.domElement.style.display = 'none';
          return;
        }
        this.modelBounds = { minY: bounds.min.y, centerX: center.x, centerZ: center.z, height: size.y };
        this.scene.add(model);

        if (model.animations && model.animations.length) {
          this.mixer = new THREE.AnimationMixer(model);
          for (const clip of model.animations) {
            this.mixer.clipAction(clip).setLoop(THREE.LoopRepeat, Infinity).play();
          }
        } else {
          console.warn('[Hard goalkeeper] FBX has no embedded animation clips');
        }

        this.ready = true;
        this.setEnabled(this.enabled);
        this.layout(this.layoutData);
        if (this.onReady) this.onReady();
      },
      undefined,
      (error) => {
        console.error('[Hard goalkeeper] FBX load failed', error);
        this.renderer.domElement.style.display = 'none';
      }
    );
  }

  setEnabled(enabled) {
    this.enabled = !!enabled;
    this.renderer.domElement.style.display = this.enabled && this.ready ? 'block' : 'none';
  }

  layout(L) {
    if (!L) return;
    this.layoutData = L;
    const W = L.W, H = L.H;
    this.renderer.setSize(W, H, false);
    this.camera.left = -W / 2;
    this.camera.right = W / 2;
    this.camera.top = H / 2;
    this.camera.bottom = -H / 2;
    this.camera.updateProjectionMatrix();

    if (!this.ready || !this.model || !this.modelBounds) return;

    // Fit the keeper to the goal height, then anchor both feet to the pitch line.
    const targetHeight = L.goalH * 0.84;
    const scale = targetHeight / this.modelBounds.height;
    const floorY = L.goalBottom - L.goalH * 0.012;
    const screenX = L.cx - W / 2;
    const screenY = H / 2 - floorY;
    this.model.scale.setScalar(scale);
    this.model.position.set(
      screenX - this.modelBounds.centerX * scale,
      screenY - this.modelBounds.minY * scale,
      -this.modelBounds.centerZ * scale
    );
    this.model.updateMatrixWorld(true);
  }

  update(dt) {
    if (!this.ready) return;
    if (this.mixer) this.mixer.update(Math.min(50, dt) / 1000);
    if (this.enabled) this.renderer.render(this.scene, this.camera);
  }
}
