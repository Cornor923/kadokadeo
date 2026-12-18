# Green Witch maps

One picture per map, one pixel per square (32 x 32 for the League), in the colours of `Level.parseSource`:

| Colour | Square |
|---|---|
| `#FFFFFF` white | wall |
| `#000000` black | floor |
| `#FF0000` red | door: 2 red squares side by side (horizontal door) or one above the other (vertical door), closing a passage of 2 squares |
| `#00FF00` green | a possible start (one drawn at random) |
| `#0000FF` blue | exit |
| the colours `c` of `Data.LEVEL_INFOS` | assets (trees, tables...) |

Exact colours only, a PNG in RGB 8 bits, without interlacing. The name of the picture is the name of the map (`league3.png`: `league3`, lower case letters, digits and `_`).

After a change, run `node resources/hx/games/greenwitch/maps/maps.mjs`: it writes `../Maps.hx`, which the game reads (never the pictures: a browser may change the colours of a picture).

## A replay plays the map it recorded

A live game records the name of its map (and how it was flipped) at frame 0 of its replay, and its replay plays that map. So:

- **adding a map**: a new picture, its name in the pool of its mode (`Level.LEAGUE_POOL`);
- **changing a map**: never the picture of a released map. Make a new picture (`league3b.png`), put it in the pool in place of the old one, and keep the old picture: the replays played on it still need it. `maps.mjs` refuses a released map whose picture changed (`maps.lock.json` keeps their hashes);
- **taking a map out**: take its name out of the pool, keep its picture.

The replays recorded before the maps were recorded (no map in the replay) still draw one of `league1`, `league2`, `league3` like their live game did (`Level.LEAGUE_LEGACY`).
