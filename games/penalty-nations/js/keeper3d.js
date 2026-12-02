import * as THREE from 'three';
import { FBXLoader } from 'three/addons/loaders/FBXLoader.js';

// عدّل هذا الجدول فقط إذا اكتشفت أن اتجاهات الغطس مختلفة في ملف FBX.
export const KEEPER_ANIMATION_MAP = {
  left: 'Diving_Save_1',
  right: 'Diving_Save_2',
  highLeft: 'Diving_Save_3',
  highRight: 'Diving_Save_4',
  centerLow: 'Body_Block',
  centerMid: 'Catch_1',
  centerHigh: 'Catch_2',
  missLeft: 'Miss_1',
  missRight: 'Miss_2'
};

const PREVIEW_ONLY = new Set(['All_Motions']);
const IDLE_NAME = 'Idle';
const RETURN_FADE_SECONDS = 0.3;

export class Keeper3D {
  constructor(app, url, onReady) {
    this.app = app;
    this.url = url;
    this.onReady = onReady;
    this.ready = false;
    this.enabled = false;
    this.mixer = null;
    this.model = null;
    this.actions = new Map();
    this.currentAction = null;
    this.currentName = null;
    this.layoutData = null;
    this.clock = new THREE.Clock();
    this.shotToken = 0;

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

    // ظل بيضاوي ناعم أسفل القدمين، مستقل عن صورة الملعب.
    const shadowMaterial = new THREE.MeshBasicMaterial({
      color: 0x071008,
      transparent: true,
      opacity: 0.28,
      depthWrite: false,
      side: THREE.DoubleSide
    });
    this.shadow = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), shadowMaterial);
    this.shadow.renderOrder = 2;
    this.scene.add(this.shadow);

    // تحميل FBX مرة واحدة فقط. لا نُنشئ نسخة ثانية من المجسم.
    this.loader = new FBXLoader();
    this.loader.load(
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
          console.error('[Penalty Nations keeper] Invalid FBX model bounds', size);
          this.renderer.domElement.style.display = 'none';
          return;
        }
        this.modelBounds = {
          minY: bounds.min.y,
          centerX: center.x,
          centerZ: center.z,
          height: size.y
        };
        this.scene.add(model);

        this.mixer = new THREE.AnimationMixer(model);
        const clips = Array.isArray(model.animations) ? model.animations : [];
        for (const name of [
          IDLE_NAME, 'Catch_1', 'Catch_2', 'Body_Block',
          'Diving_Save_1', 'Diving_Save_2', 'Diving_Save_3', 'Diving_Save_4',
          'Miss_1', 'Miss_2'
        ]) {
          const clip = THREE.AnimationClip.findByName(clips, name);
          if (!clip || PREVIEW_ONLY.has(name)) {
            console.warn('[Penalty Nations keeper] Missing animation clip:', name);
            continue;
          }
          this.actions.set(name, this.mixer.clipAction(clip));
        }

        // All_Motions معاينة فقط: لا ننشئ له Action ولا نشغّله.
        this.mixer.addEventListener('finished', (event) => {
          if (event.action !== this.currentAction || this.currentName === IDLE_NAME) return;
          this.returnToIdle();
        });

        this.ready = true;
        this.layout(this.layoutData);
        this.playIdle(true);
        this.setEnabled(this.enabled);
        if (this.onReady) this.onReady();
      },
      undefined,
      (error) => {
        console.error('[Penalty Nations keeper] FBX load failed', error);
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

    this.shadow.position.set(screenX, screenY + L.goalH * 0.012, 12);
    this.shadow.scale.set(L.goalW * 0.19, L.goalH * 0.035, 1);
  }

  playIdle(immediate = false) {
    const idle = this.actions.get(IDLE_NAME);
    if (!idle) return;
    if (this.currentAction === idle && !immediate) return;
    idle.enabled = true;
    idle.reset();
    idle.setLoop(THREE.LoopRepeat, Infinity);
    idle.clampWhenFinished = false;
    idle.fadeIn(immediate ? 0 : RETURN_FADE_SECONDS);
    idle.play();
    if (this.currentAction && this.currentAction !== idle) {
      this.currentAction.fadeOut(immediate ? 0 : RETURN_FADE_SECONDS);
    }
    this.currentAction = idle;
    this.currentName = IDLE_NAME;
  }

  returnToIdle() {
    this.playIdle(false);
  }

  playOnce(name, durationMs) {
    const action = this.actions.get(name);
    if (!action) {
      console.warn('[Penalty Nations keeper] Cannot play missing clip:', name);
      this.returnToIdle();
      return false;
    }

    const previous = this.currentAction;
    action.enabled = true;
    action.reset();
    action.setLoop(THREE.LoopOnce, 1);
    action.clampWhenFinished = true;
    if (Number.isFinite(durationMs) && durationMs > 0) {
      action.setDuration(Math.max(0.12, durationMs / 1000));
    }
    action.setEffectiveWeight(1);
    action.fadeIn(0.12);
    action.play();
    if (previous && previous !== action) previous.fadeOut(0.12);

    this.currentAction = action;
    this.currentName = name;
    console.info('[Penalty Nations keeper] Playing animation:', name);
    return true;
  }

  playForShot(target, result, durationMs, goal) {
    if (!this.ready || !this.enabled) return;
    const dx = target.x - goal.cx;
    const nx = dx / Math.max(1, goal.goalW * 0.5);
    const height = THREE.MathUtils.clamp(
      (goal.goalBottom - target.y) / Math.max(1, goal.goalH), 0, 1
    );
    const side = nx < -0.18 ? 'left' : nx > 0.18 ? 'right' : 'center';

    let name;
    if (result === 'save') {
      if (side === 'center') {
        name = height > 0.70 ? KEEPER_ANIMATION_MAP.centerHigh : height > 0.35 ? KEEPER_ANIMATION_MAP.centerMid : KEEPER_ANIMATION_MAP.centerLow;
      } else if (height > 0.62) {
        name = side === 'left' ? KEEPER_ANIMATION_MAP.highLeft : KEEPER_ANIMATION_MAP.highRight;
      } else {
        name = side === 'left' ? KEEPER_ANIMATION_MAP.left : KEEPER_ANIMATION_MAP.right;
      }
    } else {
      name = side === 'left' ? KEEPER_ANIMATION_MAP.missLeft : KEEPER_ANIMATION_MAP.missRight;
    }

    // كل ركلة تلغي أي مؤقّت سابق، وتُشغّل كليباً واحداً حتى وصول الكرة.
    this.shotToken++;
    this.playOnce(name, durationMs);
  }

  update(dt) {
    if (!this.ready) return;
    if (this.mixer) this.mixer.update(Math.min(50, dt) / 1000);
    if (this.enabled) this.renderer.render(this.scene, this.camera);
  }
}
