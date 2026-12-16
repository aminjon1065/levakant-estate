#!/usr/bin/env python3
"""Музыка и звуки ролика «Семейный чат»: одна сетка долей, считается от первого кадра.

100 ударов в минуту: доля = 18 кадров (30 к/с), такт = 72 кадра, всего 9 тактов = 648 кадров = 21,6 с. Ре мажор.
Аккорды по тактам: D · D · D · Bm7 · G · A7sus · Bm7 · A7sus · D. Первые два такта (чат) — без бочки и баса.
Сообщения в чате, галочки и цена — звуки той же тональности на долях.
Результат: audio/track.wav (48 кГц, стерео). Нужны numpy и scipy.
"""
import os, wave
import numpy as np
import scipy.signal as sg

SR, FPS, N = 48000, 30, 648
BEAT = 18          # кадров в доле
E8 = 9             # кадров в восьмой
n = int(round(N / FPS * SR))
TAIL = SR * 3
rng = np.random.default_rng(7)
dry = np.zeros((2, n + TAIL)); send = np.zeros((2, n + TAIL))

def at(frame): return int(round(frame / FPS * SR))
def hz(m): return 440.0 * 2 ** ((m - 69) / 12)
def tt(dur): return np.arange(int(dur * SR)) / SR

def put(sig, frame, gain=1.0, pan=0.0, rev=0.0):
    """sig — моно или (2, n). pan от −1 до 1. rev — доля в реверберацию."""
    s = np.asarray(sig); i = at(frame)
    if s.ndim == 1:
        a = np.pi / 4 * (pan + 1); s = np.stack([s * np.cos(a), s * np.sin(a)]) * np.sqrt(2)
    m = min(s.shape[1], dry.shape[1] - i)
    dry[:, i:i + m] += s[:, :m] * gain
    if rev: send[:, i:i + m] += s[:, :m] * gain * rev

def lp(x, fc, order=2): return sg.sosfilt(sg.butter(order, fc, 'low', fs=SR, output='sos'), x)
def hp(x, fc, order=2): return sg.sosfilt(sg.butter(order, fc, 'high', fs=SR, output='sos'), x)
def bp(x, lo, hi, order=2): return sg.sosfilt(sg.butter(order, [lo, hi], 'band', fs=SR, output='sos'), x)

# ——— голоса ———
def pluck(m, dur=1.8, bright=1.0):
    f = hz(m); t = tt(dur); env = np.exp(-t / 0.42) * (1 - np.exp(-t / 0.004))
    s = (np.sin(2 * np.pi * f * t) + 0.42 * np.sin(2 * np.pi * f * 1.003 * t + 0.7)
         + 0.62 * bright * np.exp(-t / 0.30) * np.sin(2 * np.pi * 2 * f * t)
         + 0.40 * bright * np.exp(-t / 0.20) * np.sin(2 * np.pi * 3 * f * t + 0.3)
         + 0.24 * bright * np.exp(-t / 0.13) * np.sin(2 * np.pi * 4 * f * t + 1.1)
         + 0.16 * bright * np.exp(-t / 0.08) * np.sin(2 * np.pi * 5 * f * t)
         + 0.10 * bright * np.exp(-t / 0.05) * np.sin(2 * np.pi * 7 * f * t + 0.5))
    return s * env * 0.72

def bell(m, dur=2.4):
    f = hz(m); t = tt(dur)
    s = np.sin(2 * np.pi * f * t) * np.exp(-t / 0.75) + 0.28 * np.sin(2 * np.pi * 2.76 * f * t) * np.exp(-t / 0.28) + 0.10 * np.sin(2 * np.pi * 5.4 * f * t) * np.exp(-t / 0.10)
    return s * (1 - np.exp(-t / 0.003)) * 0.55

def pad(notes, dur, attack=0.55, release=1.1):
    """Тёплая подложка: несколько гармоник, два чуть расстроенных голоса на канал."""
    t = tt(dur + release); out = np.zeros((2, len(t)))
    for m in notes:
        f = hz(m)
        for ch, cents in ((0, (-4.0, 7.0)), (1, (4.0, -7.0))):
            for c in cents:
                ff = f * 2 ** (c / 1200); ph = rng.uniform(0, 2 * np.pi, 8)
                for h in range(1, 8): out[ch] += np.sin(2 * np.pi * ff * h * t + ph[h]) / h ** 1.35
    env = np.ones(len(t)); a = int(attack * SR); r = int(release * SR)
    env[:a] = 0.5 - 0.5 * np.cos(np.pi * np.arange(a) / a); env[-r:] = 0.5 + 0.5 * np.cos(np.pi * np.arange(r) / r)
    out = np.stack([hp(lp(out[0], 3400), 160), hp(lp(out[1], 3400), 160)]) * env
    return out / (len(notes) * 5.2)

def bass(m, dur):
    f = hz(m); t = tt(dur + 0.15)
    env = (1 - np.exp(-t / 0.008)) * np.exp(-t / 0.9); env[-int(0.12 * SR):] *= np.linspace(1, 0, int(0.12 * SR))
    return lp((np.sin(2 * np.pi * f * t) + 0.28 * np.sin(2 * np.pi * 2 * f * t) + 0.06 * np.sin(2 * np.pi * 3 * f * t)) * env, 520) * 0.47

def kick():
    t = tt(0.42); f = 44 + 78 * np.exp(-t / 0.028); ph = 2 * np.pi * np.cumsum(f) / SR
    s = np.sin(ph) * np.exp(-t / 0.15); s[:int(0.003 * SR)] += lp(rng.standard_normal(int(0.003 * SR)), 3000) * 0.25
    k = int(0.005 * SR); s[:k] += bp(rng.standard_normal(k), 1800, 5200) * np.linspace(1, 0, k) * 0.5
    return lp(s, 6000) * 0.88

def rim():
    t = tt(0.16); s = bp(rng.standard_normal(len(t)), 1500, 6500) * np.exp(-t / 0.034) + 0.35 * np.sin(2 * np.pi * 1750 * t) * np.exp(-t / 0.012)
    return s * 0.55

def shaker(acc=1.0):
    t = tt(0.07); return hp(rng.standard_normal(len(t)), 6500) * (1 - np.exp(-t / 0.004)) * np.exp(-t / 0.024) * 0.26 * acc

def whoosh(dur=0.5, lo=500, hi=5200):
    k = int(dur * SR); x = rng.standard_normal(k); a = bp(x, lo, lo * 2.2); b = bp(x, hi / 2.2, hi)
    u = np.linspace(0, 1, k); env = np.sin(np.pi * u) ** 2
    return ((1 - u) * a + u * b) * env * 0.22

def tap(m):
    t = tt(0.5); f = hz(m)
    s = np.sin(2 * np.pi * f * t) * np.exp(-t / 0.055) + 0.3 * np.sin(2 * np.pi * 2 * f * t) * np.exp(-t / 0.02)
    s[:int(0.002 * SR)] += hp(rng.standard_normal(int(0.002 * SR)), 3000) * 0.3
    return s * (1 - np.exp(-t / 0.001)) * 0.3

def pop():
    """Звук нового сообщения: короткий тон, скользящий вверх."""
    t = tt(0.14); f = np.linspace(540, 1040, len(t)); ph = 2 * np.pi * np.cumsum(f) / SR
    return np.sin(ph) * np.exp(-t / 0.04) * (1 - np.exp(-t / 0.002)) * 0.5

# ——— гармония ———
D = dict(bass=38, pad=[50, 57, 64, 66, 69], arp=[62, 69, 76, 78, 69, 76, 74, 69])
Bm = dict(bass=35, pad=[47, 54, 57, 62, 66], arp=[59, 66, 74, 78, 69, 74, 71, 66])
G = dict(bass=43, pad=[43, 50, 57, 59, 66], arp=[55, 62, 71, 74, 69, 71, 78, 74])
A = dict(bass=45, pad=[45, 52, 55, 62, 64], arp=[57, 64, 74, 76, 67, 74, 69, 64])
BARS = [D, D, D, Bm, G, A, Bm, A, D]
BAR = 4 * BEAT

for b, ch in enumerate(BARS):
    f0 = b * BAR; last = b == len(BARS) - 1; light = b < 2
    put(pad(ch['pad'], (BAR / FPS) * (1.0 if not last else 0.95), attack=0.6 if b == 0 else 0.4, release=1.1), f0, gain=0.62 if not last else 0.7, rev=0.35)
    if last:
        # финал: ударные смолкают, аккорд раскрывается вверх
        put(bass(38, 2.3), f0, gain=0.9)
        for i, m in enumerate((50, 57, 62, 66, 69, 76)): put(pluck(m, 2.5, 0.8), f0 + i * 0.8, gain=0.62, pan=(-0.4 + 0.16 * i), rev=0.55)
        for i, m in enumerate((74, 81, 86, 90)): put(bell(m, 2.4), f0 + i * E8, gain=0.34 - 0.03 * i, pan=(0.35 if i % 2 else -0.3), rev=0.9)
        put(kick(), f0, gain=0.75)
        continue
    for e in range(8):
        fr = f0 + e * E8
        if not light and e in (0, 4): put(kick(), fr, gain=0.82)
        if not light and e == 7 and b in (3, 5, 7): put(kick(), fr, gain=0.42)
        if e in (2, 6): put(rim(), fr, gain=0.55 if light else 0.9, pan=0.12, rev=0.35)
        put(shaker((1.0 if e % 2 else 0.55) * (0.7 if light else 1.0)), fr, pan=(-0.35 if e % 2 else 0.3))
    if b == 7: put(rim(), f0 + 67, gain=0.6, pan=-0.2, rev=0.4)
    if not light:
        put(bass(ch['bass'], 0.8), f0, gain=0.95); put(bass(ch['bass'], 0.22), f0 + 3 * E8, gain=0.7); put(bass(ch['bass'], 0.8), f0 + 4 * E8, gain=0.9)
        if b in (3, 5, 7): put(bass(ch['bass'] + 7, 0.2), f0 + 7 * E8, gain=0.6)
    for e, m in enumerate(ch['arp']):
        if light and e % 2: continue                      # в чате перебор реже: слышно сообщения
        put(pluck(m, 1.4, 0.9 if e % 2 == 0 else 0.65), f0 + e * E8, gain=(0.5 if e % 4 == 0 else 0.36) * (0.8 if light else 1.0), pan=(-0.3 if e % 2 == 0 else 0.3), rev=0.45)

# сообщения в чате и желания вверху кадра
for fr in (36, 72, 108): put(pop(), fr, gain=0.9, pan=-0.15, rev=0.35)
for fr in (144, 216, 288, 360, 432, 504): put(pop(), fr, gain=0.7, pan=-0.15, rev=0.35)
# галочки — на второй доле каждого ответа, каждая выше предыдущей
for fr, m in ((162, 81), (234, 83), (306, 86), (378, 88)): put(bell(m, 1.8), fr, gain=0.34, pan=0.2, rev=0.9); put(pluck(m - 12, 1.2, 1.0), fr, gain=0.4, pan=0.1, rev=0.5)
# рассрочка: «переплата» сбегает к нулю — пассаж вниз; цена — на третьей доле
for i, m in enumerate((86, 83, 81, 78, 74)): put(pluck(m, 0.7, 1.0), 444 + i * 3, gain=0.36, pan=0.3 - 0.15 * i, rev=0.5)
put(pluck(71, 1.6, 1.0), 468, gain=0.62, rev=0.6); put(bell(83, 1.6), 468, gain=0.22, pan=0.25, rev=0.9)
put(bell(88, 2.0), 522, gain=0.26, pan=0.2, rev=0.9)                 # срок сдачи
for fr in (138, 210, 282, 354, 426, 498): put(whoosh(0.4, 500, 4800), fr, gain=0.6, pan=(0.2 if (fr // 72) % 2 else -0.2), rev=0.3)
# подъём к финалу
k = at(36); u = np.linspace(0, 1, k); put(hp(rng.standard_normal(k), 2500) * u ** 2.2 * 0.12, 540, pan=0.0, rev=0.5)

# ——— общая реверберация ———
def ir(seed):
    r = np.random.default_rng(seed); t = tt(2.2); x = r.standard_normal(len(t)) * np.exp(-t / 0.5)
    x = bp(x, 280, 6500); pre = int(0.018 * SR); return np.concatenate([np.zeros(pre), x]) / np.sqrt(np.sum(x ** 2))
wet = np.stack([sg.fftconvolve(send[0], ir(11))[:dry.shape[1]], sg.fftconvolve(send[1], ir(23))[:dry.shape[1]]])
mix = dry + wet * 0.5

# ——— сведение: без резких пиков, короткое появление и уход ———
mix = np.stack([hp(mix[0], 32), hp(mix[1], 32)])[:, :n]
mix = mix + 0.6 * np.stack([bp(mix[0], 1400, 6500, 1), bp(mix[1], 1400, 6500, 1)])   # немного ясности: подъём в области 1,5–6 кГц
mix /= np.max(np.abs(mix)) / 0.9
mix = np.tanh(mix * 1.9) / np.tanh(1.9) * 0.89
fi_, fo_ = int(0.012 * SR), int(0.55 * SR)
mix[:, :fi_] *= np.linspace(0, 1, fi_); mix[:, -fo_:] *= 0.5 + 0.5 * np.cos(np.pi * np.arange(fo_) / fo_)

out = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'audio'); os.makedirs(out, exist_ok=True)
with wave.open(os.path.join(out, 'track.wav'), 'wb') as w:
    w.setnchannels(2); w.setsampwidth(2); w.setframerate(SR); w.writeframes((mix.T * 32767).astype('<i2').tobytes())
rms = np.sqrt(np.mean(mix ** 2)); print('сэмплов', mix.shape[1], 'длительность', round(mix.shape[1] / SR, 3), 'пик', round(float(np.max(np.abs(mix))), 3), 'RMS дБ', round(20 * np.log10(rms), 1))
