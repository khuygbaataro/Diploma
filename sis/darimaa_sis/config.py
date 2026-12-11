"""Settings, read from environment variables or a .env file."""

from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

PACKAGE_DIR = Path(__file__).resolve().parent
DEFAULT_DATA = PACKAGE_DIR / "demo_data.json"


def load_env_file(path: str | os.PathLike[str]) -> dict[str, str]:
    """Reads KEY=VALUE lines from a .env file. Lines starting with # are skipped."""
    values: dict[str, str] = {}
    file = Path(path)
    if not file.is_file():
        return values
    for raw in file.read_text(encoding="utf-8").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, value = line.split("=", 1)
        values[key.strip()] = value.strip().strip('"').strip("'")
    return values


@dataclass(frozen=True)
class Settings:
    """What the student information system needs."""

    # Moodle sends this token to read the classes. Without it the API answers nobody.
    api_token: str = ""
    # The JSON file with the semesters, subjects, teachers, students and classes.
    data_file: Path = DEFAULT_DATA
    # The path the pages are served under behind a proxy, such as /darimaa-sis. Empty at the root.
    base_path: str = ""

    @classmethod
    def load(cls, env_file: str | os.PathLike[str] | None = None) -> "Settings":
        """Reads the settings: environment variables win over the .env file."""
        file_values = load_env_file(env_file if env_file is not None else Path.cwd() / ".env")

        def value(name: str) -> str:
            return os.environ.get(name, file_values.get(name, "")).strip()

        data = value("SIS_DATA_FILE")
        return cls(
            api_token=value("SIS_API_TOKEN"),
            data_file=Path(data) if data else DEFAULT_DATA,
            base_path=clean_base_path(value("SIS_BASE_PATH")),
        )


def clean_base_path(path: str) -> str:
    """Turns "darimaa-sis/" or "/darimaa-sis" into "/darimaa-sis", and "/" or "" into ""."""
    path = path.strip().strip("/")
    return f"/{path}" if path else ""
