## 0.1.0

The first version of PISTIL, the planner for your cultivation rooms.

### What's new

- **Rooms.** Each room's canopy in square metres, how many days it takes to clean and reset, its light, and the sensors for its daily climate.
- **Cultivars.** The beats each cultivar needs to hit. Days to root clones, preferred vege, flower and dry days, plants per m², days of Athena Fade, and extras like defoliating on flower day 21.
- **Planning a grow.** Pick the room, when it goes in and the cultivars, and split the canopy between them. PISTIL works out the plants and lays out every checkpoint. A grow can follow the room's last one. It goes in the day after the room reset, or on the reset's last day if you tick that box.
- **Dates that move together.** Tick a checkpoint off late, or change its date, and PISTIL shows what hangs off it and asks whether that moves too, in this grow and the grows after it in the room.
- **Today.** What's overdue, due today and coming up across every room, with a Done button on each, and every room at a glance.
- **Photos.** Add photos from your phone as the grow goes. They're shrunk on the phone first, grouped by grow day, and kept for looking back on.
- **Daily climate.** Each lights-on and lights-off period's average temperature, humidity, VPD and CO2, from the room's sensors in Home Assistant.
- **Batch IDs.** Each cultivar in a grow gets an ID like 261214-CultivarA, from a format you set. Change any one as you go.
- **A log for when things go wrong.** Errors show a reference, and Settings shows the log with a download for support.
- **On your Home Assistant dashboard.** `sensor.pistil_upcoming` and a sensor for each room, plus a ready-made card to paste in.
- **Light or dark.** In Chill Division's look, with PISTIL's own rose.
