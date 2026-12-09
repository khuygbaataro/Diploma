# Туршилтын оюутны веб (darimaa-sis)

Moodle-ийн «Teacher & Student Assistant» plugin-ийг туршихад зориулсан жижиг оюутны веб.
Улирал, хичээл, багш, анги, хичээлийн хуваарь, оюутны жагсаалтыг хадгалж, Moodle-д API-аар өгнө.
Доторх бүх хүн, код зохиомол. Жинхэнэ сургуулийн оюутны веб ижил API өгвөл Moodle түүнтэй ч
адилхан ажиллана.

Moodle талд сургалтын менежер *Site administration > Courses > Оюутны вебээс хичээл үүсгэх*
хуудсанд улирлаа сонгоод «Шалгах» дарна. Moodle юу үүсгэх, хэнийг элсүүлэхийг харуулна. Менежер
баталгаажуулсны дараа л:

- улирлын хичээлийн ангилал үүснэ;
- хичээл, багш бүрт нэг Moodle хичээл үүснэ (оюутанд нуугдмал);
- багшийн хэд хэдэн анги тухайн хичээл дотор бүлэг (group) болно;
- багш «editingteacher», оюутан «student» үүргээр гараар элсүүлэх (manual) аргаар элсэнэ.

Moodle данс үүсгэдэггүй, хэнийг ч хасдаггүй. Данс нь байхгүй хүнийг жагсааж харуулна.

## Ажиллуулах (өөрийн компьютер дээр)

```bash
cd sis
python -m venv venv
venv/bin/pip install -r requirements-dev.txt     # Windows: venv\Scripts\pip
cp .env.example .env                             # SIS_API_TOKEN-д урт санамсаргүй утга бич
venv/bin/uvicorn --factory darimaa_sis.app:create_app --host 127.0.0.1 --port 8200
```

Хөтөч дээр http://127.0.0.1:8200 нээвэл улирал, хуваарь, ангиудыг Монгол хэлээр харна.

Тест: `venv/bin/pytest`

Moodle-ийн curl хамгаалалт `localhost`, `127.0.0.1` руу хандахыг хориглодог. Тиймээс Moodle-оос
холбогдохдоо оюутны вебийг нийтийн домэйн нэрээр (жишээ нь `https://sis.example.edu.mn`) нээнэ.

## API

Хүсэлт бүр `Authorization: Bearer <SIS_API_TOKEN>` толгойтой байна. Буруу эсвэл байхгүй токен:
401. Токен тохируулаагүй бол: 503. Хариу нь JSON.

### GET /api/v1/semesters

```json
{"semesters": [
  {"code": "2026-1", "name": "2026-2027 оны хичээлийн жил, намар", "startdate": "2026-09-01",
   "enddate": "2026-12-25", "current": true}
]}
```

### GET /api/v1/semesters/{code}/classes

Байхгүй улирал: 404.

```json
{"semester": {"code": "2026-1", "name": "...", "startdate": "2026-09-01", "enddate": "2026-12-25", "current": true},
 "classes": [
  {"id": "2026-1-SW101-1A",
   "subject": {"code": "SW101", "name": "Программчлалын үндэс", "credits": 3},
   "teacher": {"code": "demo26teacher", "lastname": "Болд", "firstname": "Сарангэрэл"},
   "group": "1A",
   "schedule": [{"day": 1, "start": "08:00", "end": "09:30", "room": "301"}],
   "students": [{"code": "demo26b001", "lastname": "...", "firstname": "..."}]}
 ]}
```

- `id`, `code` — үсэг, тоо, `.`, `_`, `-` л байна, 100 тэмдэгтээс ихгүй.
- Багшийн код Moodle-ийн аль талбартай таарахыг plugin-ий «Оюутны веб» тохиргооны
  «Багшийн кодын талбар»-аар, оюутны кодыг plugin-ий «Student code field»-ээр сонгоно.
- Хуваарь (`schedule`) одоогоор зөвхөн оюутны вебийн хуудсанд харагдана, Moodle уншдаггүй.

`GET /healthz` токенгүй, `{"ok": true}` буцаана.

## Өөрийн өгөгдөл

`demo_data.json`-ийн бүтэцтэй JSON файл бэлдээд `.env`-д `SIS_DATA_FILE=/зам/data.json` гэж
заана. Файлыг асаахад шалгадаг: алдаатай бол сервер асахгүй, алдааг нь хэлнэ.

## Сервер дээр байршуулах

Ботын адил `/opt/darimaa-sis`-д, `darimaa` хэрэглэгчээр ажиллана. Доорх `[...]`-г өөрийнхөөрөө солино.

```bash
sudo rsync -a /opt/darimaa-src/sis/ /opt/darimaa-sis/
sudo python3 -m venv /opt/darimaa-sis/venv
sudo /opt/darimaa-sis/venv/bin/pip install -r /opt/darimaa-sis/requirements.txt
sudo cp /opt/darimaa-sis/.env.example /opt/darimaa-sis/.env
sudo nano /opt/darimaa-sis/.env                  # SIS_API_TOKEN
sudo chown -R darimaa:darimaa /opt/darimaa-sis
sudo chmod 600 /opt/darimaa-sis/.env
sudo cp /opt/darimaa-sis/deploy/darimaa-sis.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now darimaa-sis
curl http://127.0.0.1:8200/healthz
```

Дараа нь вэб сервер дээр `[sis.your-domain]` домэйныг `127.0.0.1:8200` руу дамжуулж (ботын
`bot/deploy/*.conf`-ийн адил), HTTPS сертификат авна. Moodle-д: *Site administration > Courses >
Оюутны веб* — хаяг `https://[sis.your-domain]`, токен `.env`-ийн `SIS_API_TOKEN`.

Цаашид `sudo bash /opt/darimaa-src/tools/server_update.sh` оюутны вебийг ч шинэчилнэ
(`/opt/darimaa-sis/venv` байвал). `.env`, `data.json` хадгалагдана.
