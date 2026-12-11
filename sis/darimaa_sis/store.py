"""Keeps the data in memory and saves the changes made on the admin pages.

A change is made on a copy of the raw data and checked by Catalogue before it is kept, so a broken
change never reaches the pages or the API. The file is replaced in one step: a crash halfway leaves
the old file.
"""

from __future__ import annotations

import copy
import json
import os
import tempfile
import threading
from pathlib import Path
from typing import Callable

from .data import Catalogue


class Store:
    def __init__(self, raw: dict, save_file: Path | None = None) -> None:
        self._lock = threading.Lock()
        self._raw = copy.deepcopy(raw)
        self.catalogue = Catalogue(self._raw)
        self.save_file = save_file

    @classmethod
    def from_file(cls, data_file: Path, save_file: Path | None = None) -> "Store":
        return cls(Catalogue.from_file(data_file).raw, save_file)

    @property
    def raw(self) -> dict:
        """A copy of the raw data."""
        return copy.deepcopy(self._raw)

    def change(self, edit: Callable[[dict], None]) -> Catalogue:
        """Applies edit to a copy of the raw data, checks it, saves it and makes it the data.

        Raises DataError when the result is not valid; then nothing changes.
        """
        with self._lock:
            raw = copy.deepcopy(self._raw)
            edit(raw)
            catalogue = Catalogue(raw)
            if self.save_file is not None:
                self._write(raw)
            self._raw = raw
            self.catalogue = catalogue
            return catalogue

    def _write(self, raw: dict) -> None:
        path = Path(self.save_file)
        path.parent.mkdir(parents=True, exist_ok=True)
        handle, temp = tempfile.mkstemp(prefix=".data-", suffix=".json", dir=path.parent)
        try:
            with os.fdopen(handle, "w", encoding="utf-8") as file:
                json.dump(raw, file, ensure_ascii=False, indent=1)
                file.write("\n")
            os.replace(temp, path)
        except BaseException:
            Path(temp).unlink(missing_ok=True)
            raise
