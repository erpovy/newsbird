var e=Math.PI*2,t=1179,n=1967,r=590,i=984,a=26,o=.42,s=4096e3,c=`
attribute vec2 aPos;
void main() { gl_Position = vec4(aPos, 0.0, 1.0); }
`,l=`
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
  vec2 q = clamp(p, vec2(0.0), vec2(${t}.0, ${n}.0)) / 1000.0 - vec2(0.6, 1.0);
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

  vec2 q = clamp(p, vec2(0.0), vec2(${t}.0, ${n}.0)) / 1000.0 - vec2(0.6, 1.0);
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
`;function u(e,t,n){let r=e.createShader(t);return e.shaderSource(r,n),e.compileShader(r),e.getShaderParameter(r,e.COMPILE_STATUS)||console.error(e.getShaderInfoLog(r)),r}function d(e,t,n,r){let i=1+2*n*r,a=r*r,o=1/(i+n*n*a),s=(i*e.x+n*e.v+n*n*a*t)*o;e.v=(e.v+n*a*(t-e.x))*o,e.x=s}function f(e,n){let r=e/Math.max(n,1);return r>=1?t*Math.sqrt(r)/e:t/e}function p(t,{speed:n=1,rings:p=1,intensity:m=1,interactive:h=!0}={}){let g=t.querySelector(`canvas`),_=g?.getContext(`webgl`,{alpha:!1,antialias:!1,depth:!1,stencil:!1}),v=()=>t.classList.add(`chrome-arcs--fallback`);if(!_){v();return}let y=_.createProgram();if(_.attachShader(y,u(_,_.VERTEX_SHADER,c)),_.attachShader(y,u(_,_.FRAGMENT_SHADER,l)),_.linkProgram(y),!_.getProgramParameter(y,_.LINK_STATUS)){v();return}_.useProgram(y),_.bindBuffer(_.ARRAY_BUFFER,_.createBuffer()),_.bufferData(_.ARRAY_BUFFER,new Float32Array([-1,-1,3,-1,-1,3]),_.STATIC_DRAW);let b=_.getAttribLocation(y,`aPos`);_.enableVertexAttribArray(b),_.vertexAttribPointer(b,2,_.FLOAT,!1,0,0);let x=e=>_.getUniformLocation(y,e),S=x(`uRes`),C=x(`uView`),w=x(`uMotion`),T=x(`uSeed`);_.uniformMatrix3fv(x(`uTint`),!1,new Float32Array([1,0,0,0,1,0,0,0,1]));let E=!window.matchMedia(`(prefers-reduced-motion: reduce)`).matches&&n>0,D={x:0,on:0},O={x:0,v:0},k={x:0,v:0},A=0,j=0,M=1,N=1,P=0,F=-1,I=0,L=!document.hidden,R=performance.now(),z=()=>{L&&!P&&(P=requestAnimationFrame(V))};function B(){let e=g.getBoundingClientRect(),t=Math.min(window.devicePixelRatio||1,2,Math.sqrt(s/Math.max(e.width*e.height,1)));A=Math.max(1,Math.round(e.width*t)),j=Math.max(1,Math.round(e.height*t)),(g.width!==A||g.height!==j)&&(g.width=A,g.height=j),N=f(e.width,e.height),M=N*e.width/A,_.viewport(0,0,A,j),z()}function V(t){P=0;let s=F<0?0:Math.min(Math.max(t-F,0)/1e3,.05);F=t,E&&(I=(t-R)/1e3*n);let c=(I/10%1+1)%1,l=h?D.on:0;d(O,l?(D.x-537)*o:0,s,4),d(k,l,s,5);let u=E?a*Math.sin(e*c):0;_.uniform2f(S,A,j),_.uniform4f(C,r,i,M,Math.max(p,.1)),_.uniform3f(w,c,u+O.x,m*(1+.08*Math.max(k.x,0))),_.uniform1f(T,E?Math.floor(I*30)%97:0),_.drawArrays(_.TRIANGLES,0,3);let f=Math.abs(O.v)+Math.abs(k.v)+Math.abs(k.x-l)<.001;L&&(E||!f)&&(P=requestAnimationFrame(V))}new ResizeObserver(B).observe(g),B(),h&&(window.addEventListener(`pointermove`,e=>{let t=g.getBoundingClientRect();D.x=r+(e.clientX-t.left-t.width/2)*N,D.on=1,z()},{passive:!0}),document.documentElement.addEventListener(`pointerleave`,()=>{D.on=0,z()})),document.addEventListener(`visibilitychange`,()=>{L=!document.hidden,F=-1,z()}),g.addEventListener(`webglcontextlost`,e=>{e.preventDefault(),cancelAnimationFrame(P),v()}),z()}document.querySelectorAll(`[data-chrome-arcs]`).forEach(e=>p(e));