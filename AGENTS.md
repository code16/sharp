# Sharp development

## Frontend dev server

- When working on Sharp, only use `npm run dev` from the repository root: it serves Sharp's own assets (`resources/js/sharp.ts`) for the demo app.
- Do not run `npm run dev` or `npm run build` in `demo/`. The demo's Vite setup only builds its own small extension CSS, and its build output (`demo/public/build`) is committed: rebuilding it creates unrelated changes in the diff. Only touch it when the task is specifically about the demo's own assets.
