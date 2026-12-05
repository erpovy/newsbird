/*
 * Chrome Arcs background: glossy black chrome rings, each catching an iridescent streak of light.
 * Vanilla-JS port of "Chrome Arcs" by Louis Studios (https://studios.lou15.com); shader unchanged.
 *
 * Usage: <div data-chrome-arcs><canvas></canvas></div>, then initChromeArcs(root).
 * Without WebGL the root gets the .chrome-arcs--fallback class (CSS gradient version).
 */

// One loop in seconds: every ring moves out one place and the light sways once.
const LOOP = 10;
const TAU = Math.PI * 2;
// The reference is 1179 x 1967 px; everything below is measured in its pixels.
const REF_W = 1179;
const REF_H = 1967;
const VIEW_X = 590;
const VIEW_Y = 984;
// How far the light sways each loop, and how far the pointer pulls it (reference px).
const SWAY = 26;
const PULL = 0.42;
// Device pixels per frame at most; larger screens render at a lower pixel ratio.
const MAX_PIXELS = 2560 * 1600;

const VERT = `
attribute vec2 aPos;
void main() { gl_Position = vec4(aPos, 0.0, 1.0); }
`;

const FRAG = `
precision highp float;
uniform vec2 uRes;
uniform vec4 uView;
uniform vec3 uMotion;
uniform mat3 uTint;
uniform float uSeed;

const vec2 C = vec2(3777.39, 2674.21);
const float R0 = 6657.9;
const float D1 = 2264.66;
const float LNQ = 0.0670042;

float sq(float x) { return x * x; }

const float CORE = 0.24;
const vec2 TAIL_R = vec2(0.40033, 0.33513);
const vec2 TAIL_G = vec2(0.38067, 0.32096);
const vec2 TAIL_B = vec2(0.35736, 0.32278);
const float BLOOM = 2.2;
float hash(vec2 p) { return fract(sin(dot(p, vec2(12.9898, 78.233))) * 43758.5453); }

float nudge(vec2 p) {
  vec2 q = clamp(p, vec2(0.0), vec2(${REF_W}.0, ${REF_H}.0)) / 1000.0 - vec2(0.6, 1.0);
  float X = q.x, Y = q.y;
  return -0.01066 + Y * (-0.0588 + Y * (0.02479 + Y * 0.12054))
    + X * (0.00943 + Y * (0.08212 + Y * 0.05649)) + X * X * (0.06149 - 0.00377 * Y) - 0.01411 * X * X * X;
}

float envelope(vec2 q, float a, float bx, float by, float bxx, float byy, float bxy, float cap) {
  return exp(min(a + bx * q.x + by * q.y + bxx * q.x * q.x + byy * q.y * q.y + bxy * q.x * q.y, cap));
}

vec2 meet(float ra, float x0, float sx) {
  float A = x0 - 1000.0 * sx - C.x;
  float a = sx * sx + 1.0, b = 2.0 * (A * sx - C.y), c = A * A + C.y * C.y - ra * ra;
  float y = (-b - sqrt(max(b * b - 4.0 * a * c, 0.0))) / (2.0 * a);
  return vec2(atan(y - C.y, x0 + sx * (y - 1000.0) - C.x), y);
}

float radius(float k) { return R0 - D1 * exp(LNQ * (k - 1.0)); }

float lobe(float d, float outer, float inner) {
  return 1.0 * exp(-sq(d / CORE)) + 0.31106 * exp(-abs(d) / (d > 0.0 ? outer : inner));
}
vec3 sheen(float phi) {
  return vec3(
    16.614 * lobe(phi - 0.11247, TAIL_R.x, TAIL_R.y),
    16.018 * lobe(phi + 0.040111, TAIL_G.x, TAIL_G.y),
    16.169 * lobe(phi + 0.17831, TAIL_B.x, TAIL_B.y));
}

vec3 band(float kp, float t, float th, float r, float w, float aa, vec4 env) {
  float m = uView.w, flow = uMotion.x;
  float kc = 4.5 + (kp + 0.5 - flow - 4.5) / m;

  float crest = 0.46263 + 0.070742 * (kc - 4.0) - 0.0040818 * (degrees(th) + 150.0);
  float spread = t < crest ? max(0.38553 - 0.071703 * (kc - 4.0), 0.03) : 0.12301;
  vec3 col = vec3(env.x * exp(-sq((t - crest) / spread)));
  col += env.y * exp(-sq((1.0 - t) / 0.16965)) * vec3(0.55, 0.7, 1.0);

  float t0 = 0.26151 + 0.032207 * (kc - 4.5);
  float ta = meet(radius(4.5 + (kp + t0 - flow - 4.5) / m), 536.54 + uMotion.y, 0.014062).x;
  float u = (th - ta) * r / w;
  float dt = t - t0;
  float bend = dt < 0.0 ? 8.3036 : 3.5178 - 0.021064 * (kc - 4.5);
  float phi = (-u + bend * dt * dt - 0.37954) * (1.0471 - 0.14429 * (kc - 4.5));
  col += uTint * sheen(phi) * env.w;
  col += BLOOM * env.w * exp(-sq((phi - 0.12) / 0.42) - sq(dt / 0.2)) * vec3(1.0, 0.9, 0.78);

  float rw = sqrt(0.000144 + aa * aa * 0.35);
  float prof = 0.012 / rw * exp(-sq(t / rw));
  if (prof > 1e-4) {
    float rk = radius(4.5 + (kp - flow - 4.5) / m);
    vec2 g = meet(rk, 613.43 + uMotion.y, 0.0);
    float s = (th - g.x) * rk;
    float hl = max(137.51 + 0.37297 * (g.y - 1000.0), 10.0);
    float o = -s - hl, i = s - hl;
    vec3 glint = exp(-max(max(vec3(o - 20.938, o, o + 31.302), vec3(i + 20.938, i, i - 31.302)), 0.0) / 76.225);
    col += prof * (vec3(env.z) + uTint * (25.0 * env.w * glint));
  }
  return col;
}

vec3 encode(vec3 c) {
  c = clamp(c, 0.0, 1.0);
  return mix(c * 12.92, 1.055 * pow(c, vec3(1.0 / 2.4)) - 0.055, step(0.0031308, c));
}

void main() {
  vec2 fc = vec2(gl_FragCoord.x, uRes.y - gl_FragCoord.y);
  vec2 p = uView.xy + (fc - 0.5 * uRes) * uView.z;
  vec2 d = p - C;
  float r = length(d);
  float th = atan(d.y, d.x);
  float gap = max(R0 - r, 1.0);
  float m = uView.w;
  float K = 4.5 + (1.0 + log(gap / D1) / LNQ + nudge(p) - 4.5) * m + uMotion.x;
  float w = gap * LNQ / m;
  float aa = uView.z / w;

  vec2 q = clamp(p, vec2(0.0), vec2(${REF_W}.0, ${REF_H}.0)) / 1000.0 - vec2(0.6, 1.0);
  float body = envelope(q, -3.7092, 2.4996, -4.3156, -4.975, -1.6414, 0.77581, 0.5);
  vec4 env = vec4(
    body,
    min(sqrt(body) * exp(-2.9914), 1.65),
    envelope(q, -9.7404, 26.18, -13.223, -19.901, -6.2186, 16.602, 1.0),
    envelope(q, -1.8032, -1.5862, -0.34234, -12.467, -1.9718, 7.467, 1.0) * uMotion.z
  );

  float kp = floor(K);
  float t = K - kp;
  vec3 col = band(kp, t, th, r, w, aa, env);
  if (t < aa * 0.5) col = mix(band(kp - 1.0, t + 1.0, th, r, w, aa, env), col, 0.5 + t / aa);
  else if (t > 1.0 - aa * 0.5) col = mix(band(kp + 1.0, t - 1.0, th, r, w, aa, env), col, 0.5 + (1.0 - t) / aa);

  col = encode(1.0 - exp(-col * 0.69504));
  col += (hash(fc + uSeed) - 0.5) * (3.0 / 255.0);
  gl_FragColor = vec4(clamp(col, 0.0, 1.0), 1.0);
}
`;

function compile(gl, type, src) {
    const shader = gl.createShader(type);
    gl.shaderSource(shader, src);
    gl.compileShader(shader);
    if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
        console.error(gl.getShaderInfoLog(shader));
    }
    return shader;
}

// Critically damped spring, integrated implicitly so any frame time is stable.
function spring(s, target, dt, omega) {
    const f = 1 + 2 * dt * omega;
    const oo = omega * omega;
    const det = 1 / (f + dt * dt * oo);
    const x = (f * s.x + dt * s.v + dt * dt * oo * target) * det;
    s.v = (s.v + dt * oo * (target - s.x)) * det;
    s.x = x;
}

// Reference px per CSS px: a square shows the middle 1179 px, wider boxes show more sideways.
function viewScale(w, h) {
    const aspect = w / Math.max(h, 1);
    return aspect >= 1 ? (REF_W * Math.sqrt(aspect)) / w : REF_W / w;
}

/**
 * @param {HTMLElement} root  element holding a <canvas>
 * @param {{speed?: number, rings?: number, intensity?: number, interactive?: boolean}} [options]
 */
export function initChromeArcs(root, { speed = 1, rings = 1, intensity = 1, interactive = true } = {}) {
    const canvas = root.querySelector('canvas');
    const gl = canvas?.getContext('webgl', { alpha: false, antialias: false, depth: false, stencil: false });
    const fallback = () => root.classList.add('chrome-arcs--fallback');

    if (!gl) {
        fallback();
        return;
    }

    const prog = gl.createProgram();
    gl.attachShader(prog, compile(gl, gl.VERTEX_SHADER, VERT));
    gl.attachShader(prog, compile(gl, gl.FRAGMENT_SHADER, FRAG));
    gl.linkProgram(prog);
    if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) {
        fallback();
        return;
    }
    gl.useProgram(prog);

    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
    const loc = gl.getAttribLocation(prog, 'aPos');
    gl.enableVertexAttribArray(loc);
    gl.vertexAttribPointer(loc, 2, gl.FLOAT, false, 0, 0);

    const u = (name) => gl.getUniformLocation(prog, name);
    const uRes = u('uRes'), uView = u('uView'), uMotion = u('uMotion'), uSeed = u('uSeed');
    gl.uniformMatrix3fv(u('uTint'), false, new Float32Array([1, 0, 0, 0, 1, 0, 0, 0, 1]));

    const moving = !window.matchMedia('(prefers-reduced-motion: reduce)').matches && speed > 0;
    const pointer = { x: 0, on: 0 };
    const shift = { x: 0, v: 0 };
    const hover = { x: 0, v: 0 };
    let cw = 0, ch = 0, ref = 1, scale = 1;
    let raf = 0, last = -1, clock = 0, visible = !document.hidden;
    const start = performance.now();

    const kick = () => {
        if (visible && !raf) raf = requestAnimationFrame(frame);
    };

    function resize() {
        const r = canvas.getBoundingClientRect();
        const dpr = Math.min(window.devicePixelRatio || 1, 2, Math.sqrt(MAX_PIXELS / Math.max(r.width * r.height, 1)));
        cw = Math.max(1, Math.round(r.width * dpr));
        ch = Math.max(1, Math.round(r.height * dpr));
        if (canvas.width !== cw || canvas.height !== ch) {
            canvas.width = cw;
            canvas.height = ch;
        }
        scale = viewScale(r.width, r.height);
        ref = (scale * r.width) / cw;
        gl.viewport(0, 0, cw, ch);
        kick();
    }

    function frame(now) {
        raf = 0;
        const dt = last < 0 ? 0 : Math.min(Math.max(now - last, 0) / 1000, 1 / 20);
        last = now;
        // The flow follows wall time, so a dropped frame never slows it down.
        if (moving) clock = ((now - start) / 1000) * speed;
        const lap = (((clock / LOOP) % 1) + 1) % 1;

        const on = interactive ? pointer.on : 0;
        spring(shift, on ? (pointer.x - 537) * PULL : 0, dt, 4);
        spring(hover, on, dt, 5);
        const sway = moving ? SWAY * Math.sin(TAU * lap) : 0;

        gl.uniform2f(uRes, cw, ch);
        gl.uniform4f(uView, VIEW_X, VIEW_Y, ref, Math.max(rings, 0.1));
        gl.uniform3f(uMotion, lap, sway + shift.x, intensity * (1 + 0.08 * Math.max(hover.x, 0)));
        gl.uniform1f(uSeed, moving ? Math.floor(clock * 30) % 97 : 0);
        gl.drawArrays(gl.TRIANGLES, 0, 3);

        const settled = Math.abs(shift.v) + Math.abs(hover.v) + Math.abs(hover.x - on) < 1e-3;
        if (visible && (moving || !settled)) raf = requestAnimationFrame(frame);
    }

    new ResizeObserver(resize).observe(canvas);
    resize();

    // The background sits behind the page, so the pointer is tracked on the window.
    if (interactive) {
        window.addEventListener('pointermove', (e) => {
            const r = canvas.getBoundingClientRect();
            pointer.x = VIEW_X + (e.clientX - r.left - r.width / 2) * scale;
            pointer.on = 1;
            kick();
        }, { passive: true });
        document.documentElement.addEventListener('pointerleave', () => {
            pointer.on = 0;
            kick();
        });
    }

    // Stop rendering in background tabs.
    document.addEventListener('visibilitychange', () => {
        visible = !document.hidden;
        last = -1;
        kick();
    });

    canvas.addEventListener('webglcontextlost', (e) => {
        e.preventDefault();
        cancelAnimationFrame(raf);
        fallback();
    });

    kick();
}
