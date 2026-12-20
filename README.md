# LightYears

School learning platform built on Moodle.

| Folder | What it is |
|---|---|
| `moodle/public/local/lightyears` | The LightYears Moodle plugin: portals (teacher, student, family, director, academy), AI features, Course Studio bridge |
| `course-studio` | LightYears Course Studio: course, assessment and lesson authoring (Node + React), deployed at studio.lightyears.tech |
| `schools` | School content and resources |
| `deploy` | Deployment scripts and server configuration |

Moodle core is not in this repository. Install Moodle 5.0 and place the plugin in `local/lightyears`.
Secrets (AI keys, the studio shared secret) live only on the server and in Moodle settings, never in Git.
