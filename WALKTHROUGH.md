# A walk through PISTIL

Every page of PISTIL, on a desktop and on a phone. The rooms, cultivars and grows are made up, the photos are drawings, and it's Monday 9 November in every picture. Tap or click a picture to see it full size.

In Home Assistant, PISTIL opens from the sidebar, beside Home Assistant's own menu. These pictures show PISTIL on its own.

- [Today](#today)
- [Rooms](#rooms)
- [A room](#a-room)
- [Editing a room](#editing-a-room)
- [A grow](#a-grow)
- [Photos](#photos)
- [A checkpoint](#a-checkpoint)
- [When dates move](#when-dates-move)
- [Planning a grow](#planning-a-grow)
- [The dates, before you plan](#the-dates-before-you-plan)
- [Cultivars](#cultivars)
- [Editing a cultivar](#editing-a-cultivar)
- [Settings](#settings)
- [Log](#log)
- [What's new](#whats-new)
- [After an update](#after-an-update)
- [In the dark](#in-the-dark)

The pictures come from `php tests/capture_screenshots.php` (see [DEVELOPMENT.md](DEVELOPMENT.md)), so they can be taken again whenever a page changes.

## Today

The page PISTIL opens on. What needs doing now, what's coming up in the next two weeks across every room, and a card for each room. Each card shows where its grow is up to, how its canopy is split, what's next, and yesterday's lights-on and lights-off climate.

Tap Done to tick something off, or Add photo to take one for that grow. Here GR2's lollipop was due yesterday. Taking clones says how many, extra included, like "Take 58 Cultivar C clones" for 48 plants.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/today.png" alt="Today on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/today.png" alt="Today on a phone" width="250"></td>
</tr>
</table>

## Rooms

Every room at a glance, with the same cards as Today, and Add a room. GR1 is in flower with two cultivars, GR2 is in vege, GR3 is being reset after yesterday's harvest, and GR4 is empty.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/rooms.png" alt="Rooms on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/rooms.png" alt="Rooms on a phone" width="250"></td>
</tr>
</table>

## A room

One room. Its grow now, what's coming up in the next three weeks, every grow planned or done in it, two weeks of daily climate, and what it reads from Home Assistant. A lights-off period that's missing some readings says how much it covered.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/room.png" alt="Room GR1 on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/room.png" alt="Room GR1 on a phone" width="250"></td>
</tr>
</table>

## Editing a room

The room's name, canopy and days to clean and reset, its light, and its climate sensors. PISTIL lists the lights and sensors Home Assistant has, with a filter for each, and averages any that are ticked together. With no light picked, it uses the time the lights come on and their hours in vege and flower.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/room-edit.png" alt="Editing GR1 on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/room-edit.png" alt="Editing GR1 on a phone" width="250"></td>
</tr>
</table>

## A grow

Everything about one grow. How far through it is, each cultivar's share of the canopy with its plants, clones and harvest day, the latest photos, the batch IDs, every checkpoint in order, its climate by grow day, notes, and who did what.

Each checkpoint opens with Change or Details. A batch ID can be changed here, and stays as it is once its clones are taken.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/grow.png" alt="Grow GR1 #1 on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/grow.png" alt="Grow GR1 #1 on a phone" width="250"></td>
</tr>
</table>

## Photos

A grow's photos by grow day, newest first, with who took each and its caption. A photo can be of the whole room or of one cultivar. On a phone, Add photo offers the camera or the photo library, and the photo is shrunk on the phone (1920 pixels, under 1 MB) before it's sent. Look back lists earlier grows of the same cultivars.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/photos.png" alt="GR1 #1's photos on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/photos.png" alt="GR1 #1's photos on a phone" width="250"></td>
</tr>
</table>

## A checkpoint

Tick a checkpoint off on the day it was done, with a note if you like, or change its date. It says what it hangs off. Here it's GR2's lollipop, a day overdue.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/checkpoint.png" alt="A checkpoint on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/checkpoint.png" alt="A checkpoint on a phone" width="250"></td>
</tr>
</table>

## When dates move

When a change would move other checkpoints, PISTIL shows each one with its date now and its date if it moves, in this grow and the grows after it in the room. Then it's Move them too, or Just move this one.

Here Cultivar A's harvest in GR1 is moving 3 days later. Its fade and dry come with it, and so does GR1's room reset, and with that the whole of the next grow in GR1.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/shift.png" alt="Moving a harvest on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/shift.png" alt="Moving a harvest on a phone" width="250"></td>
</tr>
</table>

## Planning a grow

Pick the room first, then when the grow goes in, straight after the room's last grow or on a date. Straight after, it goes in the day after the room reset finishes. When the reset and transplanting both fit in one day, tick the box to transplant on the reset's last day instead. The date starts at the first day the room is free.

A room holds one grow at a time, from its transplant to its room reset. Pick a date while another grow is still in the room, or one that would run into the next grow, and the form names the cultivars in the way, with their batch IDs, and the first day it can go in. PISTIL won't plan it on that date. Clones can still be taken while the grow before is in the room.

Then split the canopy between up to four cultivars. Leave a cultivar's m² empty and it takes the rest of the room, shown greyed in its box. Each takes its plants per m² from the cultivar unless you type another, and its batch ID from the format on the Settings page unless you type one. Each row shows its plants and the clones to take for them.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/plan.png" alt="Planning a grow in GR1 on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/plan.png" alt="Planning a grow in GR1 on a phone" width="250"></td>
</tr>
</table>

## The dates, before you plan

Show the dates lays out every checkpoint, and nothing is saved until you plan it. Here GR4 gets Cultivar B on 4 m², and Cultivar D, left empty, on the rest, going in on Wednesday 25 November. Their clones are taken on the 11th and the 13th, and the batch IDs end with each cultivar's abbreviation, or its name when it has none.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/plan-dates.png" alt="The planned dates for GR4 on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/plan-dates.png" alt="The planned dates for GR4 on a phone" width="250"></td>
</tr>
</table>

## Cultivars

The library of cultivars, each with its abbreviation and beats. A grow takes a copy of the beats when it's planned, so changing them changes the grows planned after that, never the ones already planned or running.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/cultivars.png" alt="Cultivars on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/cultivars.png" alt="Cultivars on a phone" width="250"></td>
</tr>
</table>

## Editing a cultivar

A cultivar's name, its abbreviation for batch IDs (optional), and its beats. Days to root clones, vege, flower and dry days, plants per m², extra clones (20% unless set) and days of Athena Fade. Extra checkpoints land on a vege day, a flower day, or so many days before harvest, like Cultivar C's lollipop on vege day 7.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/cultivar-edit.png" alt="Editing Cultivar C on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/cultivar-edit.png" alt="Editing Cultivar C on a phone" width="250"></td>
</tr>
</table>

## Settings

The entities PISTIL keeps up to date in Home Assistant, and a ready-made card to paste into a dashboard, in Home Assistant's own look or PISTIL's rose for a dark or light dashboard. What new cultivars and rooms start with, extra clones included, and what your fade is called. The batch ID format, with a box listing everything it can use and what each gives today. How much is stored, and the latest problems from the log.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/settings.png" alt="Settings on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/settings.png" alt="Settings on a phone" width="250"></td>
</tr>
</table>

## Log

What PISTIL did and what went wrong, newest first, with a download for support. Here Home Assistant was restarting at 9:10, so sending the dashboard entities and working out the climate both failed, and both were working again by 9:21. A problem is logged once, not every minute it carries on.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/logs.png" alt="The log on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/logs.png" alt="The log on a phone" width="250"></td>
</tr>
</table>

## What's new

What changed in each version, written for growers. It's also on the app's Changelog tab in Home Assistant.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/whats-new.png" alt="What's new on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/whats-new.png" alt="What's new on a phone" width="250"></td>
</tr>
</table>

## After an update

The first person to open PISTIL after an update sees what changed, once for everyone. Long notes fold away behind Show more, so it fits a phone.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/whats-new-popup.png" alt="What's new after an update, on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/whats-new-popup.png" alt="What's new after an update, on a phone" width="250"></td>
</tr>
</table>

## In the dark

PISTIL follows your device's light or dark setting, and the sun and moon button at the top switches it.

<table>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/today-dark.png" alt="Today in the dark theme on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/today-dark.png" alt="Today in the dark theme on a phone" width="250"></td>
</tr>
<tr>
<td valign="top"><img src="docs/screenshots/desktop/grow-dark.png" alt="A grow in the dark theme on a desktop" width="560"></td>
<td valign="top"><img src="docs/screenshots/mobile/grow-dark.png" alt="A grow in the dark theme on a phone" width="250"></td>
</tr>
</table>
