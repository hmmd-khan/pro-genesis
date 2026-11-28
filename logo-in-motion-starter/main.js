// Offline support (works on http://localhost or https, not file://)
if ("serviceWorker" in navigator) navigator.serviceWorker.register("sw.js");

// Put a copy of the logo into a stage and return its parts
function addLogo(stageId) {
  const stage = document.getElementById(stageId);
  stage.appendChild(document.getElementById("logo").content.cloneNode(true));
  return { ring: stage.querySelector(".ring"), core: stage.querySelector(".core") };
}

// Seamless loop rule: the last frame must match the first frame.
// Each loop must last 3 to 5 seconds.
function checkLength(name, tl) {
  const d = tl.duration();
  if (d < 3 || d > 5) console.warn(`${name} lasts ${d}s; it must be 3 to 5s.`);
}

// STYLE A: worked example (4s). Replace it with your own idea.
const a = addLogo("style-a");
const styleA = gsap.timeline({ repeat: -1, defaults: { transformOrigin: "50% 50%" } });
styleA
  .to(a.core, { rotation: 180, duration: 2, ease: "power2.inOut" }, 0)
  .to(a.core, { rotation: 360, duration: 2, ease: "power2.inOut" }, 2)
  .to(a.ring, { scale: 1.15, duration: 2, ease: "sine.inOut", yoyo: true, repeat: 1 }, 0);
checkLength("Style A", styleA);

// STYLE B: your second, clearly different style goes here.
const b = addLogo("style-b");
const styleB = gsap.timeline({ repeat: -1 });
// styleB.to(b.ring, { ... });
// checkLength("Style B", styleB);
