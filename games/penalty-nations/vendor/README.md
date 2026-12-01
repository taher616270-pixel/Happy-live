# Local PixiJS bundle

The production browser bundle is pinned to `pixi.js@8.6.6` and is copied to `vendor/pixi.min.js` during the Cloudflare Pages build from the npm package's official `dist/pixi.min.js` artifact. The game loads only this same-origin local path; no runtime CDN fallback is configured.
