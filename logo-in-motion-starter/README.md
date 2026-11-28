# Logo in Motion: starter template

## Run
1. Open a terminal in this folder.
2. Run `python -m http.server 8000` (or `python3`).
3. Visit http://localhost:8000 while online. Wait a few seconds, then it also works offline.

Opening index.html by double-click works online only.

## Edit
- Logo: the `<template id="logo">` block in `index.html`.
- Animation: `main.js` (Style A is an example, Style B is yours).
- New files (images, scripts) must be added to `FILES` in `sw.js`.

## Rules
Two distinct styles, 3-5 seconds each, seamless loop. GSAP, CSS or Anime.js only.
No video or motion-graphics tools. No loading spinners, button states, page transitions or onboarding flows.
To use Anime.js, add its script to `index.html` and to `FILES` in `sw.js`.
