# The Herald brand kit

Start with **The-Herald-Brand-Guidelines.pdf**, then open **tools/herald-cover-maker.html** in any browser to make covers.

| You need | Open |
|---|---|
| A logo for a video or dark background | `logo/png/stacked/herald-stacked-full-colour-on-dark.png` |
| A logo for paper or a white page | `logo/png/primary/herald-primary-full-colour-on-light.png` |
| A logo for a printer or sign maker | the matching file in `logo/svg/` |
| Profile picture, channel banners, video watermark | `templates/channel/` |
| A thumbnail, reel cover or quote card | the cover maker, or `templates/overlays/` in Canva or CapCut |
| Intro animation | `motion/herald-intro-16x9.mp4` or `motion/herald-intro-9x16.mp4` |
| Introduction film, with voice | `video/herald-introduction-9x16.mp4` (reels, Shorts, status) or `video/herald-introduction-16x9.mp4` (YouTube) |
| Introduction card | `templates/cards/herald-introduction-card.png`, editable in the cover maker |
| New Year 2027 cards | `templates/cards/herald-new-year-2027-post.png` (feeds), `templates/cards/herald-new-year-2027-story.png` (status, stories) |
| Name strip over video | `motion/herald-lower-third-blank.mov` (type the name on top), or the cover maker for a still one |
| Trumpet call alone | `motion/herald-call.wav` |
| Bios, titles, descriptions, episode outline | `copy/herald-copy-pack.md` |
| Your original logo files | `logo/original/` |

## Notes

- The logo was redrawn as vector from the two supplied pictures, so it stays sharp at any size. The supplied pictures are kept unchanged.
- The trumpet call is made by computer. Replace it with a recording of a real player when you can: G4, C5, G5.
- The voice in the introduction film is computer-generated (ElevenLabs, "Christian - Warm Bible & Faith Narrator"). To use a real recording, replace `video/introduction-voice.mp3` and the word timings in `video/introduction-words.json`, then run `npm run introduction` in `source/`. Captions for upload are in `video/introduction-captions.srt`.
- EB Garamond and Montserrat are free under the SIL Open Font License, included in `fonts/`.
- `source/` rebuilds everything: `npm install`, then `npm run build` (run `npm run motion` first if the intro is missing). Needs ffmpeg, and Python with numpy.
