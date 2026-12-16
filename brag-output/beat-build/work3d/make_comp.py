#!/usr/bin/env python3
"""Собирает композицию Hyperframes: composition/index.html и сцены в composition/compositions/*.html.
Времена событий считаются из долей трека (beats.json), «дыхание» свечения — из уровня баса (audio-data.json),
положение выносок — из anchors.json (где на кадре стоят этажи раздвинутого дома).
Запуск: python3 make_comp.py"""
import json, os
W = os.path.dirname(os.path.abspath(__file__)); COMP = os.path.join(W, '..', 'composition')
bj = json.load(open(os.path.join(W, 'beats.json'))); B = bj['beats']; MS = bj['mediaStart']
ad = json.load(open(os.path.join(W, 'audio-data.json'))); AN = json.load(open(os.path.join(W, 'anchors.json')))
T = 22.0; CUT_BUILD, CUT_REAL, CUT_PRICE, CUT_OUT = 1.51, 13.0, 15.5, 19.0; END_BUILD = 12.5
INK, PAPER, COPPER, COPPER_L, COPPER_D = '#0F1B28', '#F7F7F5', '#C07A3E', '#EDB582', '#8A4E1F'
r3 = lambda x: f'{x:.4f}'.rstrip('0').rstrip('.')

def bass(t):                       # пик двух нижних полос за 0,2 с после удара
    a = int(round((t + MS) * ad['fps'])); return max(max(f['bands'][0], f['bands'][1]) for f in ad['frames'][a:a + 6])
E = [bass(t) for t in B[:45]]; mx = max(E); E = [round(e / mx, 3) for e in E]

clips = []                         # (файл, дорожка, начало, конец, id): на одной дорожке клипы не пересекаются
def clip(scope, lane, start, end, cid):
    clips.append((scope, lane, start, end, cid)); return f'data-start="{r3(start)}" data-duration="{r3(end - start)}" data-track-index="{lane}"'

FONT = '''      @font-face { font-family: "RP Oswald"; src: url("assets/fonts/oswald-cyrillic.woff2") format("woff2"); font-weight: 200 700; font-style: normal; unicode-range: U+0301, U+0400-045F, U+0490-0491, U+04B0-04B1, U+2116; }
      @font-face { font-family: "RP Oswald"; src: url("assets/fonts/oswald-latin.woff2") format("woff2"); font-weight: 200 700; font-style: normal; unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD; }
      @font-face { font-family: "RP Golos"; src: url("assets/fonts/golos-cyrillic.woff2") format("woff2"); font-weight: 400 900; font-style: normal; unicode-range: U+0301, U+0400-045F, U+0490-0491, U+04B0-04B1, U+2116; }
      @font-face { font-family: "RP Golos"; src: url("assets/fonts/golos-latin.woff2") format("woff2"); font-weight: 400 900; font-style: normal; unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD; }
'''
def common(p):                     # общие классы сцены; p — её приставка, чтобы имена не встречались в двух файлах
    return FONT + f'''      #root {{ position: absolute; inset: 0; font-family: "RP Golos", sans-serif; color: {PAPER}; }}
      .{p}-layer {{ position: absolute; left: 0; top: 0; width: 1080px; height: 1920px; }}
      .{p}-d {{ font-family: "RP Oswald", sans-serif; font-weight: 600; text-transform: uppercase; line-height: 1; }}
      .{p}-k {{ font-family: "RP Golos", sans-serif; font-weight: 600; font-size: 31px; letter-spacing: 0.12em; text-transform: uppercase; line-height: 1.15; white-space: nowrap; }}
      .{p}-cu {{ color: {COPPER_L}; }}
      .{p}-sh {{ text-shadow: 0 3px 26px rgba(15, 27, 40, 0.6); }}
      .{p}-col {{ position: absolute; left: 0; width: 1080px; text-align: center; }}
      .{p}-rule {{ width: 200px; height: 6px; background: {COPPER}; margin: 0 auto; }}
      .{p}-glow {{ position: absolute; background: radial-gradient(closest-side, rgba(192, 122, 62, 0.75), rgba(192, 122, 62, 0)); }}
      .{p}-dgw {{ display: inline-block; width: 0.56em; height: var(--cell); overflow: hidden; vertical-align: top; }}
      .{p}-dgs {{ display: block; }}
      .{p}-dgs span {{ display: block; height: var(--cell); line-height: var(--cell); text-align: center; }}
      .{p}-cm {{ display: inline-block; width: 0.26em; height: var(--cell); line-height: var(--cell); text-align: center; vertical-align: top; }}
      .{p}-sp {{ display: inline-block; width: 0.2em; }}
'''
def scene(name, css, body, js):
    html = f'''<template>
  <style>
{common(name[0])}{css}  </style>
  <div id="root" data-composition-id="{name}" data-width="1080" data-height="1920">
{body}  </div>
  <script>
    (function () {{
      const tl = gsap.timeline({{ paused: true }});
{js}      window.__timelines = window.__timelines || {{}};
      window.__timelines["{name}"] = tl;
    }})();
  </script>
</template>
'''
    os.makedirs(os.path.join(COMP, 'compositions'), exist_ok=True)
    open(os.path.join(COMP, 'compositions', name + '.html'), 'w', encoding='utf-8').write(html)
SCRIM_A = 'linear-gradient(180deg, rgba(15,27,40,0.9) 0%, rgba(15,27,40,0.78) 30%, rgba(15,27,40,0) 47%)'
JSB = f'''      const B = {json.dumps([round(x, 4) for x in B[:45]])};   // доли трека, секунды ролика
      const E = {json.dumps(E)};   // бас на каждой доле, 0..1
      const beatLen = B[1] - B[0];
'''
def pulse_js(sel, a, b, base, t0):
    return f'''      for (let i = {a}; i < {b}; i++) tl.fromTo("{sel}", {{ opacity: {base} + 0.6 * E[i] }}, {{ opacity: {base}, duration: beatLen * 0.92, ease: "power2.out", immediateRender: false }}, B[i] - {r3(t0)});   // свечение «дышит» от баса
'''

# ══ 1. заявка: 0 – 1,51 ══
scene('hook', f'''      #h-sc {{ background: {SCRIM_A}; }}
      #h-1, #h-2 {{ font-size: 124px; }}
      #h-2 {{ margin-top: 18px; font-size: 126px; }}
      #h-2s {{ display: inline-block; }}
      #h-3 {{ margin-top: 44px; font-size: 42px; letter-spacing: 0.24em; padding-left: 0.24em; }}
''', f'''    <div id="h-sc" class="h-layer" data-layout-ignore></div>
    <div id="h-out" class="h-col h-sh" style="top:324px">
      <div id="h-1" class="h-d">СТРОИМ ДОМ</div>
      <div id="h-2" class="h-d">ЗА <span id="h-2s" class="h-cu">6 СЕКУНД</span></div>
      <div id="h-3" class="h-k">ЗАСЕКАЙТЕ</div>
    </div>
''', JSB + f'''      // заявка целиком стоит с кадра 0 (это и обложка); beat-grid: толчок на «6 секунд» — доля 1 ({r3(B[1])} с), «Засекайте» — доля 2 ({r3(B[2])} с)
      tl.fromTo("#h-1", {{ scale: 1.05 }}, {{ scale: 1, duration: 0.35, ease: "expo.out" }}, 0);
      tl.fromTo("#h-2s", {{ scale: 1.13 }}, {{ scale: 1, duration: 0.3, ease: "expo.out", transformOrigin: "0% 60%", immediateRender: false }}, B[1]);
      tl.fromTo("#h-3", {{ opacity: 0, filter: "blur(8px)" }}, {{ opacity: 1, filter: "blur(0px)", duration: 0.16, ease: "power4.out" }}, B[2]);
      tl.fromTo("#h-out", {{ opacity: 1, y: 0 }}, {{ opacity: 0, y: -46, duration: 0.12, ease: "power3.in" }}, B[3] - 0.13);
      tl.set({{}}, {{}}, {r3(CUT_BUILD)});
''')

# ══ 2. стройка и «что внутри»: 1,51 – 12,5 (время сцены = время ролика − 1,51) ══
S = CUT_BUILD; L = lambda t: t - S
strip = lambda n: ''.join(f'<span>{k % 10}</span>' for k in range(n + 1))
CHECK = f'<svg class="b-ok" viewBox="0 0 200 200" width="170" height="170"><polyline points="26,108 82,160 176,44" fill="none" stroke="{COPPER_L}" stroke-width="26" stroke-linecap="round" stroke-linejoin="round"/></svg>'
levels = [('НИЖНИЙ УРОВЕНЬ', '−1')] + [('ЭТАЖ', str(i)) for i in range(1, 10)] + [('МАНСАРДА', 'М'), ('КРЫША', CHECK)]
lv_caps = ''.join(f'<div class="b-k b-cu b-lvc">{cap}</div>' for cap, _ in levels)
lv_bigs = ''.join(f'<div class="b-d b-lvn">{big}</div>' for _, big in levels)
lv = f'''    <div id="b-lvo" class="b-layer"><div id="b-lv" class="b-lvp b-sh">
      <div class="b-lvcw"><div id="b-lvcs" data-layout-ignore>{lv_caps}</div></div>
      <div class="b-lvnw"><div id="b-lvns" data-layout-ignore>{lv_bigs}</div></div>
    </div></div>
'''
# выноски: где стоят этажи раздвинутого дома на кадре (anchors.json, кадр 300)
cy = lambda k: (AN[k]['y0'] + AN[k]['y1']) / 2
pitch = (cy('2') - cy('9')) / 7; left = min(AN[k]['x0'] for k in ('2', '3', '4', '5', '6', '7', '8', '9', 'ph'))
BRX = round(left - 26); grp = lambda a, b: (round(cy(a) - pitch / 2 + 6), round(cy(b) + pitch / 2 - 6))
facts = [('b-f1', 17, 'МАГАЗИНЫ В ДОМЕ', '1 647 м²', grp('1', '1')), ('b-f2', 19, '18 ПЛАНИРОВОК', '35–134 м²', grp('9', '2')), ('b-f3', 21, 'МАНСАРДА, ДО', '133,56 м²', grp('ph', 'ph'))]
fx = ''
for n, (fid, b, cap, val, (y0, y1)) in enumerate(facts):
    c = (y0 + y1) // 2
    fx += f'''    <div id="{fid}" class="b-layer">
      <div id="{fid}-out" class="b-layer">
        <div id="{fid}-lab" class="b-fxl b-sh" style="top:{max(468, c - 60)}px"><div class="b-k b-cu">{cap}</div><div class="b-d b-fxv">{val}</div></div>
        <div id="{fid}-lead" class="b-lead" style="top:{c - 2}px;width:{BRX - 432}px" data-layout-ignore></div>
        <div id="{fid}-br" class="b-br" style="left:{BRX}px;top:{y0}px;height:{y1 - y0}px" data-layout-ignore></div>
      </div>
    </div>
'''
scene('build', f'''      #b-sca-g {{ background: {SCRIM_A}; }}
      #b-scb-g {{ background: linear-gradient(90deg, rgba(15,27,40,0.93) 0%, rgba(15,27,40,0.88) 33%, rgba(15,27,40,0.62) 43%, rgba(15,27,40,0.22) 53%, rgba(15,27,40,0) 64%); }}
      #b-glow {{ left: -20px; top: 250px; width: 720px; height: 440px; }}
      #b-cap {{ position: absolute; left: 120px; top: 306px; }}
      #b-move {{ position: absolute; left: 120px; top: 352px; width: 430px; height: 242px; }}
      #b-digits {{ --cell: 242px; width: 430px; height: 242px; font-size: 220px; font-weight: 700; white-space: nowrap; }}
      #b-cap2 {{ position: absolute; left: 124px; top: 413px; font-size: 28px; }}
      .b-lvp {{ position: absolute; left: 488px; top: 306px; width: 400px; text-align: right; }}
      .b-lvcw {{ height: 36px; overflow: hidden; }}
      .b-lvc {{ height: 36px; line-height: 36px; }}
      .b-lvnw {{ height: 242px; overflow: hidden; margin-top: 10px; }}
      .b-lvn {{ height: 242px; line-height: 242px; font-size: 220px; font-weight: 700; }}
      .b-ok {{ vertical-align: middle; }}
      .b-fxl {{ position: absolute; left: 124px; width: 332px; }}
      .b-fxv {{ font-size: 68px; margin-top: 10px; white-space: nowrap; }}
      .b-fxl .b-k {{ letter-spacing: 0.07em; }}
      .b-lead {{ position: absolute; left: 432px; height: 4px; background: {COPPER_L}; }}
      .b-br {{ position: absolute; width: 16px; border-left: 4px solid {COPPER_L}; border-top: 4px solid {COPPER_L}; border-bottom: 4px solid {COPPER_L}; }}
''', f'''    <div id="b-sca" class="b-layer" data-layout-ignore><div id="b-sca-g" class="b-layer"></div></div>
    <div id="b-scb" class="b-layer" data-layout-ignore><div id="b-scb-in" class="b-layer"><div id="b-scb-g" class="b-layer"></div></div></div>
    <div id="b-timer" class="b-layer">
      <div id="b-out" class="b-layer">
        <div id="b-glow" class="b-glow" data-layout-ignore></div>
        <div id="b-in" class="b-layer b-sh">
          <div id="b-cap" class="b-k b-cu">СЕКУНДОМЕР</div>
          <div id="b-cap2" class="b-k b-cu">СЕКУНД НА СТРОЙКУ</div>
          <div id="b-move"><div id="b-digits" class="b-d" data-layout-ignore><span class="b-dgw"><span id="b-ts" class="b-dgs">{strip(6)}</span></span><span class="b-cm">,</span><span class="b-dgw"><span id="b-ta" class="b-dgs">{strip(60)}</span></span><span class="b-dgw"><span id="b-tb" class="b-dgs">{strip(600)}</span></span></div></div>
        </div>
      </div>
    </div>
{lv}{fx}''', JSB + f'''      const S = {r3(S + 0.004)};          // сцена начинается на {r3(S)} с ролика; 4 мс запаса, чтобы событие на доле попадало в тот же кадр, что и удар в съёмке
      // секундомер идёт с доли 3 ({r3(B[3])} с) до крыши на доле 15 ({r3(B[15])} с): 12 долей ≈ 6 секунд
      const H = 242, run = B[15] - S;
      const stepped = (n) => (p) => Math.min(n, Math.floor(p * n + 1e-6)) / n;   // ровно n ступеней: цифра меняется, когда набежала следующая сотая
      tl.fromTo("#b-in", {{ opacity: 0 }}, {{ opacity: 1, duration: 0.12, ease: "power2.out" }}, 0);
      tl.fromTo("#b-ts", {{ y: 0 }}, {{ y: -6 * H, duration: run, ease: stepped(6) }}, 0);
      tl.fromTo("#b-ta", {{ y: 0 }}, {{ y: -60 * H, duration: run, ease: stepped(60) }}, 0);
      tl.fromTo("#b-tb", {{ y: 0 }}, {{ y: -600 * H, duration: run, ease: stepped(600) }}, 0);
      // beat-grid: уровни дома на долях 4…15 ({r3(B[4])} … {r3(B[15])} с): подпись меняется склейкой, внутри короткий толчок
      tl.fromTo("#b-lvo", {{ opacity: 0 }}, {{ opacity: 1, duration: 0.02 }}, B[4] - S);
      for (let i = 0; i < 12; i++) {{
        if (i) {{ tl.set("#b-lvcs", {{ y: -36 * i }}, B[4 + i] - S); tl.set("#b-lvns", {{ y: -242 * i }}, B[4 + i] - S); }}
        tl.fromTo("#b-lv", {{ scale: 1.16, opacity: 0.6 }}, {{ scale: 1, opacity: 1, duration: 0.13, ease: "power4.out", transformOrigin: "100% 60%", immediateRender: false }}, B[4 + i] - S);
      }}
      tl.fromTo("#b-lvo", {{ opacity: 1 }}, {{ opacity: 0, duration: 0.1, ease: "power2.in", immediateRender: false }}, 7.9 - S);
      tl.fromTo("#b-digits", {{ scale: 1.14, color: "{PAPER}" }}, {{ scale: 1, color: "{COPPER_L}", duration: 0.36, ease: "expo.out", transformOrigin: "30% 50%", immediateRender: false }}, B[15] - S);   // стоп на 6,00
{pulse_js("#b-glow", 3, 16, 0.1, S)}      // остановленный секундомер сжимается в значок «6,00 секунд на стройку» и остаётся над выносками
      tl.fromTo("#b-glow", {{ opacity: 0.1 }}, {{ opacity: 0, duration: 0.2, immediateRender: false }}, 8.0 - S);
      tl.fromTo("#b-cap", {{ opacity: 1 }}, {{ opacity: 0, duration: 0.16, ease: "power2.in" }}, 8.0 - S);
      tl.fromTo("#b-move", {{ y: 0, scale: 1 }}, {{ y: -46, scale: 0.42, duration: 0.5, ease: "power2.inOut", transformOrigin: "0% 0%" }}, 8.0 - S);
      tl.fromTo("#b-cap2", {{ opacity: 0, filter: "blur(8px)" }}, {{ opacity: 1, filter: "blur(0px)", duration: 0.18, ease: "power4.out" }}, 8.5 - S);
      tl.fromTo("#b-sca-g", {{ opacity: 1 }}, {{ opacity: 0, duration: 0.4, ease: "power2.inOut" }}, 8.05 - S);
      tl.fromTo("#b-scb-in", {{ opacity: 0 }}, {{ opacity: 1, duration: 0.22, ease: "power2.out" }}, 8.0 - S);
      // beat-grid: выноски через долю, снизу вверх — {r3(B[17])} / {r3(B[19])} / {r3(B[21])} с
      [["b-f1", 17], ["b-f2", 19], ["b-f3", 21]].forEach(([id, b]) => {{
        tl.fromTo("#" + id + "-lab", {{ opacity: 0, filter: "blur(8px)" }}, {{ opacity: 1, filter: "blur(0px)", duration: 0.2, ease: "power4.out" }}, B[b] - S);
        tl.fromTo("#" + id + "-lead", {{ scaleX: 0 }}, {{ scaleX: 1, duration: 0.16, ease: "power3.out", transformOrigin: "0% 50%" }}, B[b] - S + 0.06);
        tl.fromTo("#" + id + "-br", {{ scaleY: 0 }}, {{ scaleY: 1, duration: 0.3, ease: "expo.out", transformOrigin: "50% 50%" }}, B[b] - S + 0.14);
        tl.fromTo("#" + id + "-out", {{ opacity: 1, filter: "blur(0px)" }}, {{ opacity: 0, filter: "blur(10px)", duration: 0.14, ease: "power2.in" }}, B[24] - S - 0.03);
      }});
      // дом захлопывается на доле 24 ({r3(B[24])} с): подписи уходят, подложка гаснет
      tl.fromTo("#b-out", {{ opacity: 1, filter: "blur(0px)" }}, {{ opacity: 0, filter: "blur(10px)", duration: 0.14, ease: "power2.in" }}, B[24] - S - 0.03);
      tl.fromTo("#b-scb-g", {{ opacity: 1 }}, {{ opacity: 0, duration: 0.34, ease: "power2.inOut" }}, B[24] - S);
      tl.set({{}}, {{}}, {r3(END_BUILD - S)});
''')

# ══ 3. настоящий дом: 13,0 – 15,5 ══
S = CUT_REAL
scene('real', f'''      #r-sc {{ background: linear-gradient(180deg, rgba(15,27,40,0.88) 0%, rgba(15,27,40,0.7) 24%, rgba(15,27,40,0) 40%); }}
      #r-flash {{ background: {PAPER}; }}
      #r-glow {{ left: 140px; top: 150px; width: 800px; height: 420px; }}
      #r-name {{ font-size: 92px; letter-spacing: 0.18em; padding-left: 0.18em; white-space: nowrap; }}
      #r-sub {{ margin-top: 28px; line-height: 1.4; white-space: normal; }}
''', f'''    <div id="r-sc" class="r-layer" data-layout-ignore></div>
    <div id="r-glow" class="r-glow" data-layout-ignore></div>
    <div class="r-col r-sh" style="top:316px">
      <div id="r-name" class="r-d">RETAN PLAZA</div>
      <div id="r-rule" class="r-rule" style="margin-top:32px" data-layout-ignore></div>
      <div id="r-sub" class="r-k">ЦЕНТР ЛЕВАКАНТА<br>УЛ. Н. АБДУЛЛОЕВА</div>
    </div>
    <div id="r-flash" class="r-layer" data-layout-ignore></div>
''', JSB + f'''      const S = {r3(S + 0.004)};
      // beat-locked: 13.00 с — «дроп» трека (сильная доля {r3(B[26])} с): вспышка, склейка 3D → визуализация, название уже стоит
      tl.fromTo("#r-flash", {{ opacity: 0.92 }}, {{ opacity: 0, duration: 0.32, ease: "power2.out" }}, 0);
      tl.fromTo("#r-rule", {{ scaleX: 0 }}, {{ scaleX: 1, duration: 0.3, ease: "expo.out" }}, 0.2);
      tl.fromTo("#r-sub", {{ opacity: 0, filter: "blur(8px)" }}, {{ opacity: 1, filter: "blur(0px)", duration: 0.18, ease: "power4.out" }}, B[27] - S);   // beat-grid {r3(B[27])} с
{pulse_js("#r-glow", 26, 31, 0.14, S)}      tl.set({{}}, {{}}, {r3(CUT_PRICE - S)});
''')

# ══ 4. цена: 15,5 – 19,0 ══
S = CUT_PRICE; price = '193160'; reels = ''
for i, ch in enumerate(price):
    n = 9 + i * 2; seq = [(int(ch) - (n - 1 - k)) % 10 for k in range(n)]
    reels += f'<span class="p-dgw"><span id="p-s{i}" class="p-dgs" data-n="{n}">' + ''.join(f'<span>{d}</span>' for d in seq) + '</span></span>' + ('<span class="p-sp"></span>' if i == 2 else '')
scene('price', f'''      #p-sc {{ background: linear-gradient(180deg, rgba(247,247,245,0.93) 0%, rgba(247,247,245,0.84) 30%, rgba(247,247,245,0) 44%); }}
      #p-cap {{ color: {INK}; font-size: 36px; letter-spacing: 0.22em; padding-left: 0.22em; }}
      #p-num {{ --cell: 214px; height: 214px; font-size: 194px; font-weight: 700; color: {INK}; white-space: nowrap; margin-top: 30px; }}
      #p-cur {{ font-size: 56px; color: {COPPER_D}; letter-spacing: 0.34em; padding-left: 0.34em; margin-top: 6px; }}
      #p-card {{ position: absolute; left: 120px; top: 858px; width: 660px; color: {INK}; }}
      .p-row {{ display: flex; align-items: baseline; gap: 22px; height: 112px; padding: 4px 34px 0; margin-bottom: 14px; white-space: nowrap; background: rgba(247, 247, 245, 0.95); border-radius: 24px; box-shadow: 0 16px 44px rgba(15, 27, 40, 0.24); }}
      .p-rb {{ font-size: 90px; color: {COPPER_D}; }}
      .p-rl {{ font-family: "RP Golos", sans-serif; font-weight: 600; font-size: 37px; color: {INK}; }}
''', f'''    <div id="p-sc" class="p-layer" data-layout-ignore></div>
    <div class="p-col" style="top:306px">
      <div id="p-cap" class="p-k">КВАРТИРЫ ОТ</div>
      <div id="p-pop"><div id="p-num" class="p-d" data-layout-ignore>{reels}</div></div>
      <div id="p-cur" class="p-d">СОМОНИ</div>
    </div>
    <div id="p-card">
      <div id="p-r1" class="p-row"><span class="p-d p-rb">0 %</span><span class="p-rl">переплаты</span></div>
      <div id="p-r2" class="p-row"><span class="p-d p-rb">до 24</span><span class="p-rl">месяцев рассрочки</span></div>
      <div id="p-r3" class="p-row"><span class="p-d p-rb">от 30 %</span><span class="p-rl">первый взнос</span></div>
    </div>
''', JSB + f'''      const S = {r3(S + 0.004)}, PH = 214;
      // beat-locked: число встаёт на 16.00 с (сильная доля {r3(B[32])} с); beat-grid: строки на {r3(B[33])} / {r3(B[34])} / {r3(B[35])} с
      tl.fromTo("#p-cap", {{ opacity: 0, filter: "blur(8px)" }}, {{ opacity: 1, filter: "blur(0px)", duration: 0.15, ease: "power4.out" }}, 0);
      tl.fromTo("#p-num", {{ opacity: 0 }}, {{ opacity: 1, duration: 0.14, ease: "power2.out" }}, 0);
      for (let i = 0; i < 6; i++) {{ const el = document.getElementById("p-s" + i), n = +el.dataset.n, d = B[32] - S - (5 - i) * 0.04; tl.fromTo(el, {{ y: 0 }}, {{ y: -(n - 1) * PH, duration: d, ease: "power3.out" }}, 0); }}   // барабаны встают слева направо, последний — на удар
      tl.fromTo("#p-pop", {{ scale: 1.1 }}, {{ scale: 1, duration: 0.34, ease: "expo.out", immediateRender: false }}, B[32] - S);
      tl.fromTo("#p-cur", {{ opacity: 0 }}, {{ opacity: 1, duration: 0.12, ease: "power2.out" }}, B[32] - S);
      [["#p-r1", 33], ["#p-r2", 34], ["#p-r3", 35]].forEach(([id, b]) => tl.fromTo(id, {{ opacity: 0, y: 40 }}, {{ opacity: 1, y: 0, duration: 0.28, ease: "expo.out" }}, B[b] - S));
      tl.set({{}}, {{}}, {r3(CUT_OUT - S)});
''')

# ══ 5. финал: 19,0 – 22,0 ══
S = CUT_OUT
scene('outro', f'''      #o-sc {{ background: linear-gradient(180deg, rgba(15,27,40,0.93) 0%, rgba(15,27,40,0.88) 38%, rgba(15,27,40,0.5) 49%, rgba(15,27,40,0) 60%); }}
      #o-glow {{ left: 140px; top: 150px; width: 800px; height: 420px; }}
      #o-name {{ font-size: 92px; letter-spacing: 0.18em; padding-left: 0.18em; white-space: nowrap; }}
      .o-j {{ font-size: 52px; }}
      #o-j1 {{ margin-top: 34px; }}
      #o-j2 {{ margin-top: 14px; color: {COPPER_L}; }}
      #o-ph {{ font-size: 88px; margin-top: 42px; white-space: nowrap; }}
      #o-ad {{ font-family: "RP Golos", sans-serif; font-weight: 500; font-size: 38px; margin-top: 14px; }}
      #o-fine {{ font-family: "RP Golos", sans-serif; font-weight: 500; font-size: 28px; margin-top: 18px; color: rgba(247, 247, 245, 0.9); }}
''', f'''    <div id="o-sc" class="o-layer" data-layout-ignore></div>
    <div id="o-glow" class="o-glow" data-layout-ignore></div>
    <div class="o-col o-sh" style="top:314px">
      <div id="o-name" class="o-d">RETAN PLAZA</div>
      <div id="o-rule" class="o-rule" style="margin-top:30px" data-layout-ignore></div>
      <div id="o-j1" class="o-d o-j">В РОЛИКЕ — 6 СЕКУНД.</div>
      <div id="o-j2" class="o-d o-j">В ЖИЗНИ — IV КВАРТАЛ 2028.</div>
      <div id="o-ph" class="o-d">+992 93 578 5555</div>
      <div id="o-ad">Левакант, ул. Н. Абдуллоева</div>
      <div id="o-fine">Изображения дома и интерьеров — визуализация</div>
    </div>
''', JSB + f'''      const S = {r3(S + 0.004)};
      // beat-locked: 19.00 с (сильная доля {r3(B[38])} с); beat-grid: «В жизни…» на {r3(B[39])} с, телефон и адрес на {r3(B[40])} с
      tl.fromTo("#o-name", {{ scale: 1.06 }}, {{ scale: 1, duration: 0.4, ease: "expo.out" }}, 0);
      tl.fromTo("#o-rule", {{ scaleX: 0 }}, {{ scaleX: 1, duration: 0.3, ease: "expo.out" }}, 0.1);
      tl.fromTo("#o-j1", {{ opacity: 0, filter: "blur(8px)" }}, {{ opacity: 1, filter: "blur(0px)", duration: 0.18, ease: "power4.out" }}, 0.1);
      tl.fromTo("#o-j2", {{ opacity: 0, scale: 1.14 }}, {{ opacity: 1, scale: 1, duration: 0.16, ease: "power4.out" }}, B[39] - S);
      tl.fromTo("#o-ph", {{ opacity: 0, y: 24 }}, {{ opacity: 1, y: 0, duration: 0.2, ease: "power4.out" }}, B[40] - S - 0.06);
      tl.fromTo("#o-ad", {{ opacity: 0 }}, {{ opacity: 1, duration: 0.16, ease: "power2.out" }}, B[40] - S - 0.06);
      tl.fromTo("#o-fine", {{ opacity: 0 }}, {{ opacity: 1, duration: 0.16, ease: "power2.out" }}, B[40] - S - 0.06);
{pulse_js("#o-glow", 38, 43, 0.12, S)}      tl.set({{}}, {{}}, {r3(T - S)});
''')

# ══ корень: съёмка, сцены, звук ══
sfx = []
def s(t, f, dur, vol, lane, sid): sfx.append(f'      <audio id="{sid}" class="clip" {clip("root", lane, t, t + dur, sid)} data-volume="{vol}" src="assets/sfx/{f}.ogg"></audio>')
s(B[3], 'interface/drop_001', 0.11, 0.45, 11, 'sx-go')
for i in range(11): s(B[4 + i], f'impact/impactSoft_medium_00{i % 5}', [0.12, 0.18, 0.14, 0.14, 0.15][i % 5], 0.5, 11, f'sx-fl{i}')
s(B[15], 'impact/impactSoft_heavy_001', 0.57, 0.55, 12, 'sx-roof')
s(B[16], 'casino/cards-pack-open-1', 0.93, 0.45, 11, 'sx-open')
for i, b in enumerate((17, 19, 21)): s(B[b], f'interface/drop_00{i + 1}', [0.11, 0.19, 0.19][i], 0.5, 12, f'sx-f{i + 1}')
s(B[24] + 0.40, 'impact/impactSoft_heavy_001', 0.57, 0.6, 11, 'sx-slam')
s(CUT_REAL, 'impact/impactBell_heavy_000', 1.48, 0.5, 11, 'sx-drop')
s(B[32], 'impact/impactBell_heavy_003', 0.65, 0.42, 11, 'sx-price')
for i, b in enumerate((33, 34, 35)): s(B[b], f'interface/drop_00{i + 1}', [0.11, 0.19, 0.19][i], 0.45, 12, f'sx-r{i + 1}')
s(CUT_OUT, 'impact/impactSoft_medium_001', 0.18, 0.5, 11, 'sx-out')
host = lambda name, a, b: f'      <div id="{name}" data-composition-id="{name}" data-composition-src="compositions/{name}.html" {clip("root", 2, a, b, name)} data-track-kind="graphics" data-width="1080" data-height="1920" style="z-index:20"></div>'
NL = '\n'
index = f'''<!doctype html>
<html lang="ru" data-resolution="portrait">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=1080, height=1920" />
    <title>Retan Plaza — Дом в такт</title>
    <script src="assets/vendor/gsap.min.js"></script>
    <style>
      * {{ margin: 0; padding: 0; box-sizing: border-box; }}
      html, body {{ margin: 0; width: 1080px; height: 1920px; overflow: hidden; background: {INK}; }}
      #root {{ position: relative; width: 1080px; height: 1920px; overflow: hidden; background: {INK}; }}
      .stage {{ position: absolute; left: 0; top: 0; width: 1080px; height: 1920px; }}
      .stage video {{ position: absolute; left: 0; top: 0; width: 1080px; height: 1920px; object-fit: contain; }}
    </style>
  </head>
  <body>
    <div id="root" data-composition-id="main" data-start="0" data-duration="{r3(T)}" data-width="1080" data-height="1920">

      <!-- съёмка: 3D-стройка (модель с сайта) → визуализация ночью → гостиная → ночной дом в замедлении -->
      <div class="stage" style="z-index:1"><video id="v-build" class="clip" {clip("root", 0, 0, CUT_REAL, 'v-build')} src="assets/video/build3d.mp4" muted playsinline></video></div>
      <div id="st-night" class="stage" style="z-index:2"><video id="v-night" class="clip" {clip("root", 0, CUT_REAL, CUT_PRICE, 'v-night')} src="assets/video/night.mp4" muted playsinline></video></div>
      <div class="stage" style="z-index:3"><video id="v-living" class="clip" {clip("root", 0, CUT_PRICE, CUT_OUT, 'v-living')} src="assets/video/living.mp4" muted playsinline></video></div>
      <div class="stage" style="z-index:4"><video id="v-end" class="clip" {clip("root", 0, CUT_OUT, T, 'v-end')} src="assets/video/night-slow.mp4" muted playsinline></video></div>

      <!-- сцены с титрами: по одной на файл в compositions/ -->
{host('hook', 0, CUT_BUILD)}
{host('build', CUT_BUILD, END_BUILD)}
{host('real', CUT_REAL, CUT_PRICE)}
{host('price', CUT_PRICE, CUT_OUT)}
{host('outro', CUT_OUT, T)}

      <!-- звук: музыка из набора Brag (Sascha Ende, ende.app, CC BY 4.0), эффекты Kenney (CC0) -->
      <audio id="music" class="clip" {clip("root", 10, 0, T, 'music')} data-media-start="{MS}" data-volume="0.5" data-fade-out="0.9" src="assets/music/{bj['track']}"></audio>
{NL.join(sfx)}
    </div>

    <script>
      window.__timelines = window.__timelines || {{}};
      const tl = gsap.timeline({{ paused: true }});
      // beat-locked: 13.00 с — «дроп» трека: кадр с настоящим домом входит чуть крупнее и встаёт на место
      tl.fromTo("#st-night", {{ scale: 1.1 }}, {{ scale: 1, duration: 0.7, ease: "expo.out" }}, {CUT_REAL});
      tl.set({{}}, {{}}, {r3(T)});
      window.__timelines["main"] = tl;
    </script>
  </body>
</html>
'''
bad = []
for scope in sorted({c[0] for c in clips}):
    for lane in sorted({c[1] for c in clips if c[0] == scope}):
        cs = sorted([c for c in clips if c[0] == scope and c[1] == lane], key=lambda c: c[2])
        bad += [(scope, lane, a[4], round(a[3], 3), b[4], round(b[2], 3)) for a, b in zip(cs, cs[1:]) if b[2] < a[3] - 1e-6]
assert not bad, bad
open(os.path.join(COMP, 'index.html'), 'w', encoding='utf-8').write(index)
print('клипов', len(clips), '| выноски:', [(f[0], f[4]) for f in facts], 'скобка x =', BRX, '| шаг этажа', round(pitch, 1))
