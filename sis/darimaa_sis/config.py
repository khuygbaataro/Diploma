"""Settings, read from environment variables or a .env file."""

from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

PACKAGE_DIR = Path(__file__).resolve().parent
DEFAULT_DATA = PACKAGE_DIR / "demo_data.json"
# The file the admin pages save to, in the working directory, unless SIS_DATA_FILE names another.
SAVED_DATA = "data.json"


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
    # The JSON file the data is read from.
    data_file: Path = DEFAULT_DATA
    # The JSON file the admin pages save to. None: changes are kept in memory only (tests).
    save_file: Path | None = None
    # The path the pages are served under behind a proxy, such as /darimaa-sis. Empty at the root.
    base_path: str = ""
    # The account of the admin pages. Without a password the admin pages are closed.
    admin_username: str = "admin"
    admin_password: str = ""
    # Signs the login cookie. Without it a key is made from the password and the token.
    secret_key: str = ""
    # Send the login cookie only over HTTPS. Turn on where the site is served over HTTPS.
    cookie_secure: bool = False
    # The address of the Moodle site, for the button that opens its sync page. Empty: no button.
    moodle_url: str = ""

    @classmethod
    def load(cls, env_file: str | os.PathLike[str] | None = None) -> "Settings":
        """Reads the settings: environment variables win over the .env file.

        The data is read from SIS_DATA_FILE, or data.json in the working directory, when that file
        exists; otherwise from the demo data. The admin pages save to that same file.
        """
        file_values = load_env_file(env_file if env_file is not None else Path.cwd() / ".env")

        def value(name: str) -> str:
            return os.environ.get(name, file_values.get(name, "")).strip()

        data = value("SIS_DATA_FILE")
        save = Path(data) if data else Path.cwd() / SAVED_DATA
        return cls(
            api_token=value("SIS_API_TOKEN"),
            data_file=save if save.is_file() else DEFAULT_DATA,
            save_file=save,
            base_path=clean_base_path(value("SIS_BASE_PATH")),
            admin_username=value("SIS_ADMIN_USERNAME") or "admin",
            admin_password=value("SIS_ADMIN_PASSWORD"),
            secret_key=value("SIS_SECRET_KEY"),
            cookie_secure=value("SIS_COOKIE_SECURE").lower() in ("1", "true", "yes", "on"),
            moodle_url=clean_moodle_url(value("SIS_MOODLE_URL")),
        )


def clean_moodle_url(url: str) -> str:
    """An http(s) address without the last slash, or "" when it is not one."""
    url = url.strip().rstrip("/")
    if not url.startswith(("https://", "http://")) or any(c in url for c in "'\"<> "):
        return ""
    return url


def clean_base_path(path: str) -> str:
    """Turns "darimaa-sis/" or "/darimaa-sis" into "/darimaa-sis", and "/" or "" into ""."""
    path = path.strip().strip("/")
    return f"/{path}" if path else ""
