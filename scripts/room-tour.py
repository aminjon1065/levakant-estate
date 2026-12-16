#!/usr/bin/env python3
"""Рум-тур: фото комнат по плану квартиры.

Точки съёмки описаны в SHOTS ниже: для каждой комнаты — кусок плана, где стоит камера и куда она смотрит,
и описание комнаты для нейросети (что слева, что справа, где окно). Координаты — пиксели картинки плана
public/img/apt/<планировка>.webp.

  python3 scripts/room-tour.py refs      куски плана с отметкой камеры и тексты запросов → assets-src/tour/
  python3 scripts/room-tour.py data      точки для сайта → src/data/tour.json
  python3 scripts/room-tour.py images    готовые фото из hf-src/tour/<планировка>-<комната>.png → public/img/tour/*.webp

Как сделаны фото: кусок плана с красной точкой (камера) и красным сектором (куда смотрит) подаётся в нейросеть
как образец вместе с текстом запроса; кадр 3:2. Результат сверяется с планом: окна, двери и мебель должны стоять
там же. Если у комнаты ключ src — отдельное фото не делается, берётся фото такой же комнаты другой планировки;
flip=True — комната зеркальная, фото на сайте отражается по горизонтали. «Такая же» значит: та же мебель у тех же
стен, окна и двери в том же порядке; размеры могут отличаться на несколько десятков сантиметров.
Нужны: pip install pillow. После изменений: npm run build
"""
import json, math, os, sys
from PIL import Image, ImageDraw

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
APT = os.path.join(ROOT, 'public', 'img', 'apt')

STYLE = ("Interior style: modern, light and calm. Warm white plaster walls, natural oak plank floor, white ceiling 2.8 m high, "
         "linen curtains, light fabric upholstery, oak and travertine details, a few matte black accents, some green plants. "
         "Soft natural daylight. Through the window: rooftops of a small Central Asian town and dry hills far away, slightly overexposed. "
         "Photorealistic real-estate interior photograph, wide-angle 20 mm lens, camera at eye level, straight verticals, no people, no text.")
HEAD = ("The reference image is an architect's floor plan of one room seen from above: walls are black, furniture is drawn with thin lines. "
        "The red dot is the camera and the red wedge shows the direction it looks. Create a photorealistic interior photograph of this exact room "
        "from this viewpoint. Keep the room proportions, the positions of windows and doors and the furniture layout exactly as in the plan. "
        "Do not show the plan, the red marks or any drawing in the result. ")

# Комнаты без окон (прихожие, ванные): без слов про шторы, дневной свет и вид из окна — иначе нейросеть дорисовывает окно
STYLE_IN = ("Interior style: modern, light and calm. Warm white plaster walls, natural oak plank floor, white ceiling 2.8 m high, "
            "light fabric upholstery, oak and travertine details, a few matte black accents, some green plants. "
            "This is an inner room: it has no windows, no glazed doors, no curtains and no view outside; all walls are solid. "
            "It is lit only by warm ceiling spotlights and hidden LED strips. "
            "Photorealistic real-estate interior photograph, wide-angle 20 mm lens, camera at eye level, straight verticals, no people, no text.")
HEAD_OUT = HEAD.replace('one room', 'one space')
STYLE_OUT = ("Photorealistic architectural photograph, wide-angle 20 mm lens, camera at eye level, straight verticals, "
             "modern light outdoor furniture, no people, no text.")

# Повторяющиеся описания
WD = "On the far short wall: a window on the left and a glazed balcony door on the right, daylight comes through them."
W1 = "On the far short wall: one window about 1.2 m wide, it is the only window."
BED_L = "a double bed with an upholstered headboard against the left wall and two small bedside tables with lamps"
BED_R = "a double bed with an upholstered headboard against the right wall and two small bedside tables with lamps"
TV = "a wall-mounted TV on a slim oak panel"
CHAIRS2 = "two rounded lounge armchairs with a small round table between them"
TILES = "Large light stone-look tiles, warm lighting. No window."

SHOTS = {
  'a35': [
    dict(k='hall', t='Прихожая', a='5,00', crop=(760, 290, 1180, 770), cam=(950, 720), look=(950, 380),
         d="A small entrance hall, 2 m wide and 2.6 m long. The apartment entrance door is on the right wall. Straight ahead: a white door to the bathroom. "
           "On the left wall: an open doorway to the kitchen. Furniture: a slim oak bench with coat hooks above it and a tall mirror, a small console."),
    dict(k='kitchen', t='Кухня', a='12,34', crop=(140, 55, 850, 790), cam=(700, 690), look=(330, 300),
         d="A kitchen-dining room, 3.4 m by 3.8 m, seen from the door in the corner. L-shaped kitchen units in the far corner: along the far wall a countertop "
           "with a sink and a tall fridge column; along the left wall the countertop continues with a gas hob. Further along the left wall, closer to the camera, "
           "one window about 1.2 m wide, it is the only window. In the centre of the room: a rectangular dining table for six with upholstered chairs."),
    dict(k='living', t='Гостиная', a='15,67', crop=(140, 720, 1180, 1300), cam=(1060, 1010), look=(300, 1000),
         d="A long narrow living-dining room, 5.5 m long and 2.85 m wide, seen from its end along the room. Straight ahead, on the far short wall: one window about 1.2 m wide. "
           "On the right long wall, near the window: a light sofa with a chaise longue and a small round coffee table in front of it. "
           "In the middle of the room, closer to the camera: a rectangular dining table for eight with upholstered chairs. The left long wall is plain, with one painting."),
    dict(k='bath', t='Ванная', a='2,10', crop=(790, 60, 1180, 340), cam=(905, 285), look=(1010, 150),
         d="A compact bathroom, only 1.7 m by 1.2 m, seen from the door. On the left: a wall-hung toilet. Across the right end of the room: a bathtub with a glass screen. "
           "Large light stone-look tiles, an oak shelf, a round mirror, warm lighting. No window."),
  ],
  'b8029': [
    dict(k='hall', t='Прихожая', a='23,61', crop=(40, 30, 1010, 720), cam=(280, 590), look=(900, 590),
         d="A spacious entrance hall of an apartment, about 2 m wide and 7 m long, seen along its length. At the far end on the right: a sitting corner with a small light sofa "
           "and a round side table. At the far end on the left: a passage towards the entrance door. On the right wall: two white interior doors. "
           "On the left wall, near the camera: a built-in wardrobe with oak fronts and a tall mirror."),
    dict(k='kitchen', t='Кухня', a='14,70', crop=(40, 840, 380, 1470), cam=(320, 905), look=(170, 1330),
         d="A kitchen-dining room, 2.8 m wide and 5.4 m long, seen from the door along the room. Along the right wall: a straight row of kitchen units with a gas hob, "
           "a tall fridge column and a sink. At the far end, by the window: a dining table for six with rounded upholstered chairs. "
           "On the far short wall: one window about 1.2 m wide. The left wall is plain."),
    dict(k='living', t='Гостиная', a='19,04', crop=(660, 640, 1010, 1470), cam=(740, 745), look=(820, 1330),
         d="A long living-dining room, 2.7 m wide and 6.9 m long, seen from the door along the room. Straight ahead, on the far short wall: one window about 1.2 m wide. "
           "In the middle of the room: a dining table for eight with upholstered chairs. At the far end, along the left wall near the window: a light sofa with a chaise longue "
           "and a round coffee table. On the right wall, opposite the sofa: a wall-mounted TV on a slim oak panel."),
    dict(k='bedroom', t='Спальня', a='13,37', crop=(350, 640, 680, 1260), cam=(440, 740), look=(540, 1150),
         d="A bedroom, 2.7 m wide and 5 m long, seen from the door along the room. On the left wall: first an open wardrobe with a clothes rail, then a double bed "
           "with an upholstered headboard against the left wall and two small bedside tables with lamps. On the right wall, opposite the bed: a wall-mounted TV. "
           "On the far short wall: a glazed door to a loggia, daylight comes through it."),
    dict(k='loggia', t='Лоджия', a='4,69', crop=(350, 1215, 680, 1470), cam=(410, 1270), look=(560, 1370),
         d="A glazed loggia, 2.7 m long and 1.8 m deep. Two rounded lounge armchairs with a small round side table between them. "
           "A wide window with a view over the town. Warm wooden floor, plants in pots, a soft throw. The space is small and cosy."),
    dict(k='bath', t='Ванная', a='3,09', crop=(40, 600, 250, 880), cam=(210, 680), look=(100, 760),
         d="A bathroom, 1.5 m wide and 2.3 m long, seen from the door. On the wall opposite the door, to the right: a washbasin on an oak vanity with a round mirror. "
           "On the left, across the end of the room: a bathtub with a glass screen. Large light stone-look tiles, warm lighting. No window."),
  ],
  'd13356': [
    dict(k='hall', t='Прихожая', a='32,31', crop=(410, 310, 1480, 870), cam=(470, 750), look=(1380, 750),
         d="A long entrance hall of a large apartment, about 2 m wide and 12 m long, seen along its length. On the right wall: a row of four white interior doors. "
           "At the far end: a sitting corner with a small light sofa and a round side table. On the left wall: a long built-in wardrobe with oak fronts, a mirror and a console. "
           "Warm ceiling lights along the hall."),
    dict(k='kitchen', t='Кухня', a='16,56', crop=(700, 790, 980, 1460), cam=(920, 880), look=(830, 1330),
         d="A kitchen-dining room, 2.7 m wide and 5.4 m long, seen from the door along the room. Along the right wall: a straight row of kitchen units with a gas hob, "
           "a tall fridge column and a sink. At the far end, by the window: a dining table for six with rounded upholstered chairs. "
           "On the far short wall: one window about 1.2 m wide. The left wall is plain, with open oak shelves."),
    dict(k='living', t='Гостиная', a='19,03', src='b8029-living', crop=(1190, 790, 1480, 1460), cam=(1255, 880), look=(1345, 1330),
         d="A long living-dining room, 2.7 m wide and 6.8 m long, seen from the door along the room. Straight ahead, on the far short wall: one window about 1.2 m wide. "
           "In the middle of the room: a dining table for eight with upholstered chairs. At the far end, along the left wall near the window: a light sofa with a chaise longue "
           "and a round coffee table. On the right wall, opposite the sofa: a wall-mounted TV."),
    dict(k='family', t='Вторая гостиная', a='18,18', crop=(400, 170, 720, 680), cam=(650, 630), look=(500, 300),
         d="A family room, 3.2 m wide and 5.4 m long, seen from the door in the corner. In the far left corner: a light corner sofa with a round coffee table. "
           "In the middle of the room: a dining table for eight with upholstered chairs. On the left wall, closer to the camera: a wide glazed door to a roof terrace, "
           "daylight comes through it. On the far wall, to the right: a white door."),
    dict(k='master', t='Спальня', a='19,10', crop=(400, 830, 730, 1460), cam=(470, 1030), look=(600, 1330),
         d="A master bedroom, 3.3 m wide and 5 m long, seen along the room. On the left wall: a double bed with an upholstered headboard against the left wall "
           "and two bedside tables with lamps. On the right wall, opposite the bed: a wall-mounted TV. In the far right corner: a small oak desk with a chair. "
           "On the far short wall: one window about 1.2 m wide with linen curtains."),
    dict(k='bedroom', t='Вторая спальня', a='13,37', src='b8029-bedroom', crop=(950, 830, 1215, 1290), cam=(1010, 885), look=(1090, 1200),
         d="A bedroom, 2.6 m wide and 4.9 m long, seen from the door along the room. On the left wall: first an open wardrobe with a clothes rail, then a double bed "
           "with an upholstered headboard against the left wall and two small bedside tables with lamps. On the right wall, opposite the bed: a wall-mounted TV. "
           "On the far short wall: a glazed door to a loggia, daylight comes through it."),
    dict(k='terrace', t='Терраса', a='65,20', crop=(20, 20, 440, 1470), cam=(235, 1400), look=(230, 500),
         d="A roof terrace on the top level of a residential building, 4 m wide and 16 m long, seen along its length. On the right: the wall of the apartment with three glazed doors. "
           "On the left: a solid parapet with a glass balustrade and an open view over a small Central Asian town and dry hills. Near the camera: two rounded lounge chairs "
           "with a small round table. In the middle: an outdoor dining table for eight. Further: another dining table for four. At the far end: an outdoor corner sofa. "
           "Wooden decking, planters with greenery, a light pergola over part of the terrace. Late afternoon daylight.", outdoor=True),
    dict(k='bath', t='Ванная', a='4,84', crop=(410, 30, 720, 200), cam=(600, 170), look=(480, 90),
         d="A bathroom, 3.1 m long and 1.45 m deep, seen from the door. At the left end: a bathtub. In the middle of the far wall: a wall-hung toilet. "
           "In the far right corner: a glass shower cabin. On the right wall: a washbasin on an oak vanity with a mirror. Large light stone-look tiles, warm lighting."),
  ],

  # ── 1-комнатные, этажи 2–8. Прихожая с диваном и столом, кухня, комната, ванная ──
  'a5046': [
    dict(k='hall', t='Прихожая', a='11,74', crop=(90, 1000, 660, 1440), cam=(600, 1370), look=(230, 1120),
         d="An entrance hall that also works as a small sitting-dining area, 4 m wide and 3 m deep, seen from the corner near the entrance door. "
           "Against the far wall, straight ahead: a two-seat light sofa. In front of the sofa: a dining table for four with upholstered chairs. "
           "On the right wall: two white interior doors side by side. The left wall is plain, with a mirror and coat hooks.", inner=True),
    dict(k='kitchen', t='Кухня', a='12,73', crop=(505, 240, 900, 1020), cam=(575, 960), look=(700, 450),
         d="A kitchen-dining room, 2.7 m wide and 4.8 m long, seen from the door along the room. Along the right wall: a straight row of kitchen units "
           "with a sink and a gas hob; in the near right corner a tall fridge column. In the centre of the room: a dining table for six with rounded upholstered chairs. "
           + WD + " The left wall is plain."),
    dict(k='room', t='Комната', a='13,88', crop=(90, 240, 515, 1020), cam=(430, 960), look=(280, 450),
         d="A bedroom, 2.9 m wide and 4.8 m long, seen from the door along the room. On the left wall: " + BED_L + ". On the right wall, opposite the bed: " + TV + ". "
           + WD + " In the near left corner, beside the camera: an open wardrobe with a clothes rail."),
    dict(k='bath', t='Ванная', a='4,88', crop=(630, 1005, 900, 1440), cam=(670, 1215), look=(830, 1290),
         d="A bathroom, 1.7 m wide and 3 m long, seen from the door in the long wall. On the opposite wall: a washbasin on an oak vanity with a round mirror, "
           "and to its left a built-in washing machine under the countertop. On the right, across the end of the room: a bathtub with a glass screen. " + TILES, inner=True),
  ],
  'a5326': [   # зеркальная a5046
    dict(k='hall', t='Прихожая', a='11,85', src='a5046-hall', flip=True, cam=(385, 1370), look=(750, 1120)),
    dict(k='kitchen', t='Кухня', a='12,73', src='a5058-kitchen', cam=(410, 960), look=(290, 450)),
    dict(k='room', t='Комната', a='13,88', src='a5046-room', flip=True, cam=(550, 960), look=(700, 450)),
    dict(k='bath', t='Ванная', a='4,88', src='a5046-bath', flip=True, cam=(310, 1215), look=(150, 1290)),
  ],
  'a5058': [
    dict(k='hall', t='Прихожая', a='11,85', src='a5046-hall', flip=True, cam=(390, 1370), look=(760, 1120)),
    dict(k='kitchen', t='Кухня', a='13,99', crop=(90, 240, 515, 1020), cam=(430, 960), look=(300, 450),
         d="A kitchen-dining room, 2.9 m wide and 4.8 m long, seen from the door along the room. Along the left wall: a straight row of kitchen units "
           "with a sink and a gas hob; in the near left corner a tall fridge column. In the centre of the room: a dining table for six with rounded upholstered chairs. "
           + WD + " The right wall is plain."),
    dict(k='room', t='Комната', a='12,96', crop=(505, 240, 900, 1020), cam=(580, 960), look=(720, 450),
         d="A bedroom, 2.7 m wide and 4.8 m long, seen from the door along the room. On the left wall: " + BED_L + ". On the right wall: near the camera "
           "an open wardrobe with a clothes rail, then, opposite the bed, " + TV + ". " + WD),
    dict(k='bath', t='Ванная', a='4,49', src='a5046-bath', flip=True, cam=(315, 1175), look=(160, 1290)),
  ],
  'a5345': [   # зеркальная a5058
    dict(k='hall', t='Прихожая', a='11,85', src='a5046-hall', cam=(610, 1370), look=(240, 1120)),
    dict(k='kitchen', t='Кухня', a='13,99', src='a5058-kitchen', flip=True, cam=(560, 960), look=(690, 450)),
    dict(k='room', t='Комната', a='12,96', crop=(95, 235, 490, 1020), cam=(410, 960), look=(280, 450),
         d="A bedroom, 2.7 m wide and 4.8 m long, seen from the door along the room. On the right wall: " + BED_R + ". On the left wall: near the camera "
           "an open wardrobe with a clothes rail, then, opposite the bed, " + TV + ". " + WD),
    dict(k='bath', t='Ванная', a='4,48', src='a5046-bath', cam=(680, 1170), look=(840, 1290)),
  ],

  # ── 1-комнатные, 9 этаж и мансарда: комнаты длиннее, без балконов ──
  'a5332': [
    dict(k='hall', t='Прихожая', a='11,70', src='a5046-hall', cam=(590, 1370), look=(220, 1110)),
    dict(k='kitchen', t='Кухня', a='17,59', crop=(490, 40, 895, 1015), cam=(560, 955), look=(690, 300),
         d="A long kitchen-dining room, 2.7 m wide and 6.6 m long, seen from the door along the room. Along the right wall, in the near half of the room: "
           "a straight row of kitchen units with a sink and a gas hob; in the near right corner a tall fridge column. At the far end, by the window: "
           "a dining table for six with rounded upholstered chairs. " + W1 + " The left wall is plain."),
    dict(k='room', t='Комната', a='19,16', crop=(70, 40, 505, 1015), cam=(415, 955), look=(270, 300),
         d="A long bedroom, 2.9 m wide and 6.6 m long, seen from the door along the room. On the left wall, in the middle of the room: " + BED_L + ". "
           "On the right wall, opposite the bed: " + TV + ". At the far end, by the window: " + CHAIRS2 + ". " + W1
           + " In the near left corner, beside the camera: an open wardrobe with a clothes rail."),
    dict(k='bath', t='Ванная', a='4,88', crop=(625, 995, 895, 1435), cam=(660, 1210), look=(800, 1095),
         d="A bathroom, 1.7 m wide and 3 m long, seen from the door in the long wall. On the left, across the end of the room: a bathtub with a glass screen. "
           "On the opposite wall, to the right: a wall-hung toilet. An oak shelf with towels. " + TILES),
  ],
  'a5365': [
    dict(k='hall', t='Прихожая', a='11,85', src='a5046-hall', flip=True, cam=(360, 1375), look=(730, 1120)),
    dict(k='kitchen', t='Кухня', a='19,26', src='a5332-kitchen', flip=True, cam=(395, 965), look=(270, 350)),
    dict(k='room', t='Комната', a='18,05', crop=(470, 25, 865, 1030), cam=(545, 965), look=(680, 350),
         d="A long bedroom, 2.7 m wide and 6.6 m long, seen from the door along the room. On the left wall, in the middle of the room: " + BED_L + ". "
           "On the right wall: near the camera an open wardrobe with a clothes rail, then, opposite the bed, " + TV + ". "
           "At the far end, by the window: " + CHAIRS2 + ". On the far short wall: one wide window, it is the only window."),
    dict(k='bath', t='Ванная', a='4,49', crop=(65, 1055, 320, 1375), cam=(285, 1180), look=(150, 1290),
         d="A bathroom, 1.7 m wide and 2.2 m long, seen from the door. Along the opposite wall: a bathtub with a glass screen. "
           "On the left, at the end of the room: a washbasin on an oak vanity with a round mirror. " + TILES, inner=True),
  ],

  # ── 2-комнатные угловые, дворовая сторона ──
  'b6329': [
    dict(k='hall', t='Прихожая', a='11,08', crop=(500, 930, 1135, 1440), cam=(1000, 1385), look=(960, 980),
         d="An entrance hall of an apartment seen from the entrance door: first a lobby 1.8 m wide and 2.3 m long, then the hall turns left into a corridor. "
           "Straight ahead, at the end of the lobby: a white interior door. On the right wall: a built-in wardrobe with oak fronts and a tall mirror. "
           "On the left wall: a slim oak bench with coat hooks above it.", inner=True),
    dict(k='kitchen', t='Кухня', a='11,29', crop=(55, 800, 520, 1350), cam=(460, 880), look=(230, 1200),
         d="A kitchen-dining room, 3 m wide and 3.9 m long, seen from the door in the corner. Along the far wall: a straight row of kitchen units with a gas hob and a sink. "
           "On the left wall, at the far end: a tall fridge column. On the right wall: one window about 1.2 m wide, it is the only window. "
           "In the centre of the room: a dining table for six with rounded upholstered chairs."),
    dict(k='living', t='Гостиная', a='15,38', crop=(55, 240, 750, 820), cam=(180, 770), look=(560, 470),
         d="A living-dining room, 4.7 m wide and 3.3 m deep, seen from a corner across the room. In the centre of the room: a dining table for eight with upholstered chairs. "
           "On the far wall, straight ahead: " + TV + ". On the left wall, from near to far: first one window about 1.2 m wide with a radiator under it, "
           "then, in the far left corner right next to the TV wall, a glazed balcony door; daylight comes through them. "
           "The right wall is plain; in its far corner a white interior door."),
    dict(k='bedroom', t='Спальня', a='11,83', src='a5345-room', cam=(1030, 900), look=(900, 450)),
    dict(k='bath', t='Ванная', a='2,14', crop=(660, 1105, 875, 1350), cam=(800, 1150), look=(760, 1300),
         d="A compact bathroom, only 1.4 m by 1.6 m, seen from the door. Straight ahead, across the end of the room: a bathtub with a glass screen. "
           "On the right wall, near the camera: a small washbasin on an oak vanity with a round mirror. " + TILES),
  ],
  'b6645': [   # зеркальная b6329
    dict(k='hall', t='Прихожая', a='11,08', src='b6329-hall', flip=True, cam=(215, 1385), look=(250, 980)),
    dict(k='kitchen', t='Кухня', a='11,29', src='b6329-kitchen', flip=True, cam=(755, 880), look=(985, 1200)),
    dict(k='living', t='Гостиная', a='15,39', src='b6329-living', flip=True, cam=(1040, 770), look=(660, 470)),
    dict(k='bedroom', t='Спальня', a='11,83', src='a5058-room', cam=(190, 900), look=(320, 450)),
    dict(k='bath', t='Ванная', a='2,14', src='b6329-bath', flip=True, cam=(415, 1150), look=(450, 1300)),
  ],
  'b6609': [   # 9 этаж: как b6329, гостиная и спальня длиннее
    dict(k='hall', t='Прихожая', a='11,08', src='b6329-hall', cam=(1005, 1385), look=(965, 980)),
    dict(k='kitchen', t='Кухня', a='11,29', src='b6329-kitchen', cam=(460, 880), look=(230, 1200)),
    dict(k='living', t='Гостиная', a='20,54', crop=(55, 60, 755, 820), cam=(650, 770), look=(400, 300),
         d="A living-dining room about 4.7 m wide and 5 m long, seen from the door in the corner. In the middle of the room: a dining table for eight with upholstered chairs. "
           "At the far end, under a window about 1.2 m wide: a light sofa with a chaise longue and a round coffee table. "
           "On the left wall: one more window about 1.2 m wide. On the right wall: " + TV + "."),
    dict(k='bedroom', t='Спальня', a='16,78', crop=(735, 60, 1140, 955), cam=(1035, 900), look=(905, 300),
         d="A long bedroom, 2.7 m wide and 6.1 m long, seen from the door along the room. On the right wall, in the middle of the room: " + BED_R + ". "
           "On the left wall, opposite the bed: " + TV + ". At the far end, by the window: " + CHAIRS2 + ". " + W1
           + " In the near left corner, beside the camera: an open wardrobe with a clothes rail."),
    dict(k='bath', t='Ванная', a='2,14', src='b6329-bath', cam=(805, 1150), look=(765, 1300)),
  ],

  # ── 2-комнатные, сторона улицы ──
  'b6559': [
    dict(k='hall', t='Прихожая', a='15,97', crop=(340, 25, 700, 850), cam=(440, 120), look=(560, 700),
         d="An entrance hall of an apartment seen from the entrance door: a corridor 1.6 m wide and 4 m long that opens into a wider sitting-dining area at the far end. "
           "In the far area: a two-seat light sofa against the left wall and a dining table for four with upholstered chairs in front of it. "
           "On the left wall of the corridor: two white interior doors. On the right wall of the corridor, near the camera: a built-in wardrobe with oak fronts and a mirror. "
           "At the far end, behind the dining table: a solid wall with a white interior door.", inner=True),
    dict(k='kitchen', t='Кухня', a='11,34', crop=(35, 240, 395, 720), cam=(340, 600), look=(180, 380),
         d="A kitchen-dining room, 2.9 m wide and 4 m long, seen from the door in the corner. Along the left wall: a straight row of kitchen units with a gas hob and a sink. "
           "On the far wall: a tall fridge column and tall oak cabinets. In the centre of the room: a dining table for six with rounded upholstered chairs. "
           "The right wall is plain, with open oak shelves. LED strips under the wall cabinets.", inner=True),
    dict(k='living', t='Гостиная', a='17,01', crop=(330, 810, 700, 1465), cam=(480, 880), look=(520, 1350),
         d="A living-dining room, 3.1 m wide and 5.7 m long, seen from the door along the room. In the middle of the room: a dining table for eight with upholstered chairs. "
           "On the left wall, beside the table: " + TV + ". At the far end, by the window: " + CHAIRS2 + ". " + W1 + " The right wall is plain, with a painting."),
    dict(k='bedroom', t='Спальня', a='15,67', crop=(35, 690, 395, 1360), cam=(300, 760), look=(200, 1250),
         d="A bedroom, 2.6 m wide and 5.9 m long, seen from the door along the room. On the right wall, in the middle of the room: " + BED_R + ". "
           "On the left wall, opposite the bed: " + TV + ". In the far right corner, by the window: a small oak desk with a chair. " + W1),
    dict(k='bath', t='Ванная', a='3,14', crop=(555, 45, 770, 285), cam=(590, 195), look=(700, 110),
         d="A compact bathroom, 1.6 m by 1.9 m, seen from the door. On the left, across the end of the room: a bathtub with a glass screen. "
           "On the opposite wall: a small washbasin on an oak vanity with a round mirror. " + TILES, inner=True),
  ],
  'b6709': [   # зеркальная b6559
    dict(k='hall', t='Прихожая', a='15,97', src='b6559-hall', flip=True, cam=(370, 120), look=(250, 700)),
    dict(k='kitchen', t='Кухня', a='11,95', src='b6559-kitchen', flip=True, cam=(470, 600), look=(630, 380)),
    dict(k='living', t='Гостиная', a='17,01', src='b6559-living', flip=True, cam=(330, 880), look=(290, 1350)),
    dict(k='bedroom', t='Спальня', a='16,56', src='b6559-bedroom', flip=True, cam=(510, 760), look=(610, 1250)),
    dict(k='bath', t='Ванная', a='3,14', src='b6559-bath', flip=True, cam=(225, 195), look=(110, 110)),
  ],
  'b7303': [
    dict(k='hall', t='Прихожая', a='18,79', crop=(640, 25, 905, 800), cam=(775, 110), look=(775, 700),
         d="A long entrance hall of an apartment, 1.9 m wide and 6.8 m long, seen from the entrance door along its length. On the right wall, near the camera: "
           "a long built-in wardrobe with oak fronts and a tall mirror. The left wall is plain. Far away, at the very end of the hall, against the end wall: "
           "a light corner sofa with cushions. Just before the sofa the hall opens to the right into a passage with white interior doors.", inner=True),
    dict(k='kitchen', t='Кухня', a='10,21', crop=(35, 440, 370, 900), cam=(320, 820), look=(160, 560),
         d="A kitchen-dining room, 2.7 m wide and 4 m long, seen from the door in the corner. Along the far wall: a straight row of kitchen units with a gas hob and a sink; "
           "in the far right corner a tall fridge column. On the left wall: one window about 1.2 m wide, it is the only window. "
           "In the centre of the room: a dining table for six with rounded upholstered chairs."),
    dict(k='living', t='Гостиная', a='18,14', crop=(545, 770, 905, 1465), cam=(640, 830), look=(720, 1350),
         d="A living-dining room, 3 m wide and 6.1 m long, seen from the door along the room. In the middle of the room: a dining table for eight with upholstered chairs. "
           "On the left wall, beside the table: " + TV + ". At the far end, along the right wall near the window: a light sofa with a chaise longue and a round coffee table. " + W1),
    dict(k='bedroom', t='Спальня', a='20,28', crop=(35, 880, 565, 1465), cam=(470, 930), look=(250, 1300),
         d="A large bedroom, 4.6 m wide, seen from the door in the corner. On the left wall: " + BED_L + ". At the far end, in a bay by a window: " + CHAIRS2 + ". "
           "On the right wall: one window about 1.2 m wide; in the far right corner a glazed balcony door. In the near right corner: an open wardrobe with a clothes rail."),
    dict(k='bath', t='Ванная', a='1,96', src='b6329-bath', cam=(560, 610), look=(600, 500)),
  ],

  # ── 2-комнатная с террасой, мансардный уровень ──
  'b8248': [
    dict(k='hall', t='Прихожая', a='19,39', crop=(490, 725, 1275, 1075), cam=(1190, 990), look=(600, 850),
         d="A wide entrance hall of an apartment, 3 m wide and 7.3 m long, seen from the entrance door along its length. On the left wall, near the camera: "
           "a light sofa with a chaise longue and a small round side table. On the right wall: three white interior doors. "
           "At the far end: a glazed door to a roof terrace, daylight comes through it. Warm ceiling lights."),
    dict(k='kitchen', t='Кухня', a='17,59', src='a5332-kitchen', cam=(1215, 695), look=(1310, 250)),
    dict(k='living', t='Гостиная', a='20,79', crop=(490, 30, 850, 755), cam=(760, 700), look=(660, 250),
         d="A living-dining room, 3.1 m wide and 6.6 m long, seen from the door along the room. In the middle of the room: a dining table for eight with upholstered chairs. "
           "On the left wall, beside the table: wide glazed double doors to a roof terrace, daylight comes through them. At the far end, by the window: " + CHAIRS2 + ". "
           "On the far short wall: one window about 1.2 m wide. The right wall is plain, with a large painting."),
    dict(k='bedroom', t='Спальня', a='19,84', src='a5332-room', cam=(1085, 700), look=(990, 250)),
    dict(k='terrace', t='Терраса', a='36,93', crop=(35, 30, 510, 1010), cam=(420, 940), look=(230, 300),
         d="A roof terrace on the top level of a residential building, 4.2 m wide and 9 m long, seen along its length. On the right: the wall of the apartment with glazed doors. "
           "On the left: a solid parapet with a glass balustrade and an open view over a small modern town of low houses with metal roofs and green trees, dry hills far away; "
           "no historic buildings, no domes, no towers. Near the camera on the left: an outdoor sofa "
           "with a low table for four. In the middle: an outdoor dining table for eight. At the far end: two rounded lounge chairs with a small round table. "
           "Wooden decking, planters with greenery, a light pergola over part of the terrace. Late afternoon daylight.", outdoor=True),
    dict(k='bath', t='Ванная', a='4,88', src='a5332-bath', cam=(1285, 890), look=(1400, 800)),
  ],
}
TWINS = {'a5345p': 'a5365', 'b6746': 'b6709'}   # мансардные планировки с тем же планом, что у этажом ниже
for twin, base in TWINS.items(): SHOTS[twin] = SHOTS[base]


def plan(lid):
    src = Image.open(os.path.join(APT, lid + '.webp')).convert('RGBA'); im = Image.new('RGB', src.size, (255, 255, 255)); im.paste(src, mask=src.split()[3]); return im


def refs():
    out = os.path.join(ROOT, 'assets-src', 'tour'); os.makedirs(out, exist_ok=True); prompts = {}
    for lid, shots in SHOTS.items():
        if lid in TWINS: continue
        p = plan(lid); W, H = p.size
        for s in shots:
            if s.get('src'): continue
            x0, y0, x1, y1 = s['crop']; x0, y0, x1, y1 = max(0, x0), max(0, y0), min(W, x1), min(H, y1)
            k = min(1500 / (x1 - x0), 1500 / (y1 - y0), 4.0)
            im = p.crop((x0, y0, x1, y1)).resize((round((x1 - x0) * k), round((y1 - y0) * k)), Image.LANCZOS); d = ImageDraw.Draw(im, 'RGBA')
            cx, cy = (s['cam'][0] - x0) * k, (s['cam'][1] - y0) * k; ang = math.atan2(s['look'][1] - s['cam'][1], s['look'][0] - s['cam'][0])
            R = min(im.size) * 0.34; fov = math.radians(38)
            pts = [(cx, cy)] + [(cx + R * math.cos(ang + fov * t / 8), cy + R * math.sin(ang + fov * t / 8)) for t in range(-8, 9)]
            d.polygon(pts, fill=(230, 30, 30, 70)); d.line([pts[1], pts[0], pts[-1]], fill=(220, 20, 20, 255), width=5)
            r = max(12, min(im.size) * 0.022); d.ellipse((cx - r, cy - r, cx + r, cy + r), fill=(220, 20, 20, 255))
            im.save(os.path.join(out, f'ref-{lid}-{s["k"]}.jpg'), quality=92)
            prompts[f'{lid}-{s["k"]}'] = (HEAD_OUT + s['d'] + ' ' + STYLE_OUT) if s.get('outdoor') else (HEAD + s['d'] + ' ' + (STYLE_IN if s.get('inner') else STYLE))
    json.dump(prompts, open(os.path.join(out, 'prompts.json'), 'w'), ensure_ascii=False, indent=1)
    print(f'Образцов: {len(prompts)} → assets-src/tour/')


def data():
    """x, y — где стоит камера (в % от плана); mx, my — где рисовать точку на плане с подписями: чуть сдвинута назад, если попадает на подпись комнаты"""
    L = json.load(open(os.path.join(ROOT, 'src', 'data', 'levakant-data.json')))['L']; out = {}
    for lid, shots in SHOTS.items():
        W, H = Image.open(os.path.join(APT, lid + '.webp')).size; rows = []
        for s in shots:
            cx, cy = s['cam']; dx, dy = s['look'][0] - cx, s['look'][1] - cy; n = math.hypot(dx, dy); dx, dy = dx / n, dy / n
            mx, my = cx, cy
            for step in range(0, 13):                        # отступаем назад по лучу обзора, пока точка не выйдет из-под подписи
                mx, my = cx - dx * step * 0.008 * W, cy - dy * step * 0.008 * W
                if not any(abs(mx - b['x'] / 100 * W) < (0.09 if b['n'] else 0.055) * W and abs(my - b['y'] / 100 * H) < 0.052 * W for b in L[lid]['labels']): break
            else: mx, my = cx, cy
            row = dict(k=s['k'], t=s['t'], a=s['a'], f=s.get('src') or f'{TWINS.get(lid, lid)}-{s["k"]}', x=round(cx / W * 100, 2), y=round(cy / H * 100, 2),
                       mx=round(mx / W * 100, 2), my=round(my / H * 100, 2), dir=round(math.degrees(math.atan2(dy, dx))))
            if s.get('flip'): row['m'] = 1                    # зеркальная комната: фото отражается по горизонтали
            rows.append(row)
        out[lid] = rows
    json.dump(out, open(os.path.join(ROOT, 'src', 'data', 'tour.json'), 'w'), ensure_ascii=False, separators=(',', ':'))
    print({k: len(v) for k, v in out.items()}, '→ src/data/tour.json')


def images():
    src = os.path.join(ROOT, 'hf-src', 'tour'); out = os.path.join(ROOT, 'public', 'img', 'tour'); os.makedirs(out, exist_ok=True)
    for lid, shots in SHOTS.items():
        if lid in TWINS: continue
        for s in shots:
            if s.get('src'): continue
            name = f'{lid}-{s["k"]}'; p = os.path.join(src, name + '.png')
            if not os.path.exists(p): print('нет файла', p); continue
            im = Image.open(p).convert('RGB'); w, h = im.size; th = round(w * 2 / 3)
            if th < h: im = im.crop((0, (h - th) // 2, w, (h - th) // 2 + th))          # кадр 3:2 по центру
            im.resize((1600, 1067), Image.LANCZOS).save(os.path.join(out, name + '.webp'), quality=80, method=6)
            im.resize((640, 427), Image.LANCZOS).save(os.path.join(out, name + '-s.webp'), quality=78, method=6)
            print(name, os.path.getsize(os.path.join(out, name + '.webp')) // 1024, 'КБ')


cmd = sys.argv[1] if len(sys.argv) > 1 else ''
if cmd == 'refs': refs()
elif cmd == 'data': data()
elif cmd == 'images': images()
else: sys.exit(__doc__)
