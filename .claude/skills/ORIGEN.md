# De dónde salen estas skills

Son copias revisadas el 2026-12-27. No se actualizan solas ni traen automatismos: son guías que Claude lee cuando le hacen falta.

| Skill | Para qué | Origen | Versión copiada | Licencia |
|---|---|---|---|---|
| systematic-debugging | Busca la causa de un fallo antes de arreglarlo | [obra/superpowers](https://github.com/obra/superpowers) | `522986dabe61efd8bee711a6ffe30df679cf6195` | MIT |
| verification-before-completion | Obliga a comprobar antes de decir que algo está hecho | [obra/superpowers](https://github.com/obra/superpowers) | `522986dabe61efd8bee711a6ffe30df679cf6195` | MIT |
| ponytail | Hace el cambio más pequeño que resuelva la tarea entera | [DietrichGebert/ponytail](https://github.com/DietrichGebert/ponytail) | `c01848810e995f356b91dfcf5d1d24fa8c5dda67` | MIT |
| frontend-design | Diseño con personalidad, sin aspecto de plantilla | [anthropics/skills](https://github.com/anthropics/skills) | `719bc4d770751e89b8937629f83a2f87bcdef070` | Apache 2.0 |
| i-have-adhd | Respuestas directas, sin relleno y con pasos | [ayghri/i-have-adhd](https://github.com/ayghri/i-have-adhd) | `658a9d0ff51e087300d864d8fa3569426337f997` | MIT |

Cambios sobre el original: en `systematic-debugging` se han quitado las menciones a otras skills de Superpowers que no están aquí.
En `i-have-adhd` se ha quitado el bloqueo que impedía a Claude usarla si no la escribías tú, y la descripción dice que solo se usa cuando se pide. No se han copiado sus automatismos (`hooks/`).
