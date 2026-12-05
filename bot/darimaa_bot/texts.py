"""Everything the bot says, in one place so it is easy to change."""

WEEKDAYS = ["Даваа", "Мягмар", "Лхагва", "Пүрэв", "Баасан", "Бямба", "Ням"]
TODAY = "Өнөөдөр"
TOMORROW = "Маргааш"
YESTERDAY = "Өчигдөр"

# Quick reply and button titles: at most 20 characters each.
MENU_PLAN = "Миний ажил"
MENU_OVERDUE = "Хоцорсон ажил"
MENU_MISSING = "Сануулга илгээх"
MENU_ATTENTION = "Анхаарах оюутан"
MENU_INACTIVE = "Идэвхгүй оюутан"
MENU_QUIZ = "Сорилын дүн"
MENU_HELP = "Тусламж"
MENU_ENROL = "Оюутан нэмэх"
YES_SEND = "Тийм, явуул"
YES_UNLINK = "Тийм, салга"
YES_ENROL = "Тийм, элсүүл"
NO = "Болих"

# The command menu of the Telegram bot.
TELEGRAM_COMMANDS = [("start", "Эхлэх"), ("help", "Тусламж, цэс")]

PROFILE_GREETING = "Сайн байна уу! Би «Багш, оюутны туслах» чатбот. Даалгаврын хугацаа, сануулгаа эндээс аваарай."


def not_linked(linkurl: str, app: str = "Messenger") -> str:
    return (
        "Сайн байна уу! Би «Багш, оюутны туслах» чатбот.\n\n"
        "Эхлээд Moodle данстайгаа холбоё:\n"
        f"1. Энэ холбоосоор ороод Moodle-д нэвтэр: {linkurl}\n"
        f"2. «Connect {app}» товчийг дар.\n"
        "3. Гарч ирсэн 8 тэмдэгттэй кодыг энд бич."
    )


LINK_OK = "Боллоо, {firstname}! Таны {app} Moodle данстай холбогдлоо."
LINK_FAILED = (
    "Код буруу эсвэл хугацаа нь дууссан байна. "
    "Moodle-ээс шинэ код аваад дахин бичээрэй: {linkurl}"
)
LINK_TOO_MANY = "Хэт олон удаа код бичлээ. Нэг цагийн дараа дахин оролдоорой."

GREETING = "Сайн байна уу, {firstname}!"
HELP_STUDENT = (
    "Доорх цэснээс сонгоорой:\n"
    "• «Миний ажил»: ойрын 7 хоногт хийх даалгавар, сорил, хоцорсон ажил\n"
    "• «Хоцорсон ажил»: хугацаа нь өнгөрсөн, хийгээгүй ажил\n"
    "Асуултаа өөрийн үгээр ч бичиж болно. «салгах» гэвэл энэ чатыг Moodle данснаас салгана."
)
HELP_TEACHER_HEADER = "Доорх цэснээс сонгоорой:"
HELP_TEACHER = (
    "\n• «Анхаарах оюутан»: хичээлдээ ороогүй, даалгавар дутуу, сорил сул оюутнууд, шалтгаантай нь"
    "\n• «Оюутан нэмэх»: оюутны кодоор хичээлдээ олноор нь элсүүлэх"
    "\n• «Сануулга илгээх»: даалгавраа илгээгээгүй оюутнуудад сануулга явуулах"
    "\n• «Сорилын дүн»: сорилын дүн сэдэв тус бүрээр, сул сэдэвтэй оюутнууд"
    "\n• «Миний ажил»: таны өөрийн ойрын ажил"
    "\n• «идэвхгүй оюутан» гэж бичвэл: сүүлийн 7 хоногт хичээлдээ ороогүй оюутнууд"
    "\nАсуултаа өөрийн үгээр ч бичиж болно. «салгах» гэвэл энэ чатыг Moodle данснаас салгана."
)
UNKNOWN = "Уучлаарай, үүнийг ойлгосонгүй. Доорх цэснээс сонгоно уу."
NON_TEXT = "Би одоогоор зөвхөн бичвэр ойлгоно. Доорх цэснээс сонгоно уу."

PLAN_HEADER = "Ойрын 7 хоногт хийх ажил:"
PLAN_EMPTY = "Ойрын 7 хоногт хийх ажил алга. Сайн байна!"
OVERDUE_HEADER = "Хугацаа нь өнгөрсөн ажил:"
OVERDUE_EMPTY = "Хугацаа нь өнгөрсөн ажил алга."
MORE_ITEMS = "…бас {count} ажил байна. Бүгдийг Moodle-ийн Timeline хэсгээс харна уу."

MISSING_EMPTY = "Сүүлийн 30 хоногт илгээгээгүй оюутантай даалгавар алга."
MISSING_HEADER = "Илгээгээгүй оюутантай даалгаврууд:"
MISSING_LINE = "{n}. {name} ({course}): {missing} оюутан, хугацаа {when}"
MISSING_PICK = "Аль даалгаврын оюутнуудад сануулга явуулах вэ?"
SEND_CONFIRM = "«{name}» даалгаврыг илгээгээгүй {missing} оюутанд сануулга явуулах уу?"
SEND_DONE = "{sent} оюутанд сануулга явлаа."
SEND_NONE = "Одоо бүгд илгээсэн байна. Сануулга явуулах хүн алга."
SEND_RECENT = "Энэ даалгаврын сануулгыг саяхан явуулсан. Дахин явуулах бол 10 минут хүлээнэ үү."
SEND_GONE = "Энэ даалгавар жагсаалтад алга. «Сануулга илгээх»-ээс дахин сонгоно уу."
CANCELLED = "За, болиулсан."

# Reports for teachers. They only show data: nothing is sent to students.
INACTIVE_HEADER = "«{course}»: идэвхгүй {count} оюутан (сүүлийн {days} хоногт ороогүй):"
INACTIVE_LINE = "• {student}: {last}, ≈{hours} цаг, илгээгээгүй даалгавар {missing}"
INACTIVE_LINE_NO_HOURS = "• {student}: {last}, илгээгээгүй даалгавар {missing}"
INACTIVE_NEVER = "огт ороогүй"
INACTIVE_DAYS_AGO = "{days} хоногийн өмнө орсон"
INACTIVE_MORE = "…бас {count} оюутан байна."
INACTIVE_HOURS_NOTE = "≈ тэмдэгтэй цаг нь Moodle-ийн бүртгэлээс тооцсон ойролцоо тоо."
INACTIVE_EMPTY = "«{course}»: сүүлийн {days} хоногт бүх оюутан орж ирсэн байна."
INACTIVE_HIDDEN = "Энэ сайт оюутны сүүлд орсон огноог нуудаг тул идэвхгүй оюутныг харуулах боломжгүй."

ATTENTION_HEADER = "«{course}»: {total} оюутнаас {count} нь анхаарал хэрэгтэй:"
ATTENTION_LINE = "• {student}: {reasons}"
ATTENTION_MORE = "…бас {count} оюутан байна. Бүгдийг Moodle-ийн «Students who need attention» хуудаснаас харна уу."
ATTENTION_NOTE = "Эдгээр нь зөвхөн анхааруулга, дүн биш. Оюутантай ярилцахад туслах зорилготой."
ATTENTION_EMPTY = "«{course}»: {total} оюутнаас анхаарал хэрэгтэй оюутан алга. Сайн байна!"
ATTENTION_HIDDEN = "Энэ сайт оюутны сүүлд орсон огноог нуудаг тул «ороогүй» шалтгаан харагдахгүй."
REASON_NEVER = "хичээлд огт ороогүй"
REASON_INACTIVE = "{days} хоног ороогүй"
REASON_MISSING = "илгээгээгүй даалгавар {count}"
REASON_NOTATTEMPTED = "өгөөгүй сорил {count}"
REASON_LOWQUIZ = "сорилын дундаж {percent}%"
REASON_WEAKTOPIC = "сул сэдэв: {topics}"

COURSES_NONE = "Moodle дээр таны заадаг хичээл олдсонгүй."
COURSE_PICK_HEADER = "Таны хичээлүүд:"
COURSE_PICK_LINE = "{n}. {name} ({students} оюутан)"
COURSE_PICK = "Аль хичээлийг харах вэ?"
COURSE_PICK_ENROL = "Аль хичээлд оюутан нэмэх вэ?"
COURSE_PICK_PAGE = "Таны хичээлүүд ({first}–{last}, нийт {total}):"
COURSE_MORE = "…бас {count} хичээл байна: «Дараах ›» дарна уу."
COURSE_NEXT = "Дараах ›"
COURSE_PREV = "‹ Өмнөх"
COURSE_GONE = "Энэ хичээл таны жагсаалтад алга. Дахин сонгоно уу."
QUIZ_PICK_HEADER = "«{course}» хичээлийн сорилууд:"
QUIZ_PICK_LINE = "{n}. {name}: {finished} оюутан өгсөн"
QUIZ_PICK = "Аль сорилын дүнг харах вэ?"
QUIZ_NONE = "«{course}» хичээлд оюутан өгсөн сорил одоогоор алга."
QUIZ_HEADER = "«{quiz}» ({course}): {attempted} оюутан өгсөн, {notattempted} оюутан өгөөгүй."
QUIZ_NO_ATTEMPTS = "«{quiz}» ({course}): одоогоор нэг ч оюутан өгөөгүй байна."
QUIZ_TOPICS_HEADER = "Сэдвүүд, хамгийн сулаас нь:"
QUIZ_TOPIC_LINE = "• {name}: дундаж {average}%"
QUIZ_WEAK_HEADER = "{threshold}%-иас доош сэдэвтэй оюутнууд:"
QUIZ_WEAK_LINE = "• {student}: сорил {percent}%, шалгалтын ойролцоо оноо ≈{estimate}/{points}. Сул сэдэв: {topics}"
QUIZ_WEAK_TOPIC = "{name} {percent}%"
QUIZ_NO_WEAK = "{threshold}%-иас доош сэдэвтэй оюутан алга."
QUIZ_MORE = "…бас {count} оюутан байна."
QUIZ_ESTIMATE_NOTE = "≈ тэмдэгтэй оноо нь сорилын хувиар бодсон ойролцоо тооцоо. Жинхэнэ шалгалтын оноо биш."
QUIZ_UNGRADED_NOTE = "Зарим хариултыг багш хараахан дүгнээгүй байна. Дүгнэсний дараа хувь өөрчлөгдөж магадгүй."

# The AI assistant answers what the rules above do not understand.
AI_NOTE = "🤖 Хиймэл оюуны тооцоо. Moodle дээрээс шалгаарай."
AI_ERROR = "Уучлаарай, одоогоор хариулж чадсангүй. Доорх цэснээс сонгоно уу."
AI_TOO_MANY = "Нэг цагт асуух боломжит тоо дууслаа. Хэсэг хугацааны дараа дахин асуугаарай, эсвэл доорх цэсийг ашиглана уу."

# A teacher's message to one student, prepared by the AI assistant and sent only after «Тийм, явуул».
MSG_CONFIRM = "Энэ мессежийг Moodle чатаар таны нэрээр явуулах уу?\n\nХэнд: {student} ({course})\n\n{text}"
MSG_SENT = "Мессеж явлаа: {student}. Оюутан Moodle чатаас хариулж болно."
MSG_GONE = "Энэ мессеж аль хэдийн явсан эсвэл хугацаа нь дууссан. Дахин асуугаарай."
MSG_NOT_YOUR_STUDENT = "Энэ оюутан тухайн хичээлд таны харах боломжтой оюутнуудын дунд алга."
MSG_CHAT_OFF = "Moodle чатаар мессеж явуулах боломжгүй байна: сайт дээр мессеж унтраалттай эсвэл танд эрх алга."
MSG_REFUSED = "Moodle мессежийг явуулсангүй. Оюутан таниас мессеж хүлээж авахгүй тохиргоотой байж магадгүй."
MSG_LENGTH = "Мессеж хоосон эсвэл хэт урт байна."

UNLINK_CONFIRM = "Энэ чатыг Moodle данснаас салгах уу? Дараа нь дахин холбож болно."
UNLINK_DONE = "Салгалаа. Дахин холбох бол Moodle-ээс шинэ код аваарай."

ERROR = "Уучлаарай, Moodle-тэй холбогдоход алдаа гарлаа. Хэсэг хугацааны дараа дахин оролдоно уу."
NO_PERMISSION = "Танд үүнийг хийх эрх алга."
PLUGIN_TOO_OLD = "Энэ үйлдэлд Moodle-ийн plugin-ийг шинэчлэх шаардлагатай. Сайтын админд хэлнэ үү."
ANONYMOUS = "Энэ даалгавар нэргүй горимтой (anonymous) тул сануулга явуулах боломжгүй."

# Enrolling students by code (plugin 0.10.0). Nobody is enrolled before «Тийм, элсүүл».
ENROL_MAX = 500
ENROL_ASK = (
    "«{course}» хичээлд нэмэх оюутнуудын кодыг энд бичээрэй.\n"
    "Excel-ээс баганаар нь хуулж болно. Нэг дор 500 хүртэл код.\n"
    "Шинэ бүртгэл үүсгэхгүй: Moodle-д бүртгэлтэй оюутныг л элсүүлнэ."
)
ENROL_HEADER = "«{course}»: {total} код шалгалаа."
ENROL_TOENROL = "✅ Элсүүлэх: {count}"
ENROL_LINE = "• {code} {name}"
ENROL_MORE = "…бас {count} оюутан."
ENROL_ENROLLED = "Аль хэдийн элссэн: {count}"
ENROL_SUSPENDED = "Элсэлт нь түр зогссон эсвэл дууссан, өөрчлөхгүй: {count}"
ENROL_NOTFOUND = "❓ Олдоогүй код ({count}): {codes}"
ENROL_NOLOGIN = "Бүртгэл нь хаагдсан, элсүүлэхгүй ({count}): {codes}"
ENROL_MULTIPLE = "Нэг кодоор хэд хэдэн бүртгэл байна, элсүүлэхгүй ({count}): {codes}"
ENROL_REPEATED = "Давхар бичигдсэн код: {count}"
ENROL_ADD_MORE = "Дахиад код нэмэх бол дараагийн мессежээр явуулаарай."
ENROL_CONFIRM = "Эдгээр {count} оюутныг элсүүлэх үү?"
ENROL_NOTHING = "Энэ жагсаалтаас элсүүлэх оюутан алга."
ENROL_DONE = "{count} оюутныг «{course}» хичээлд элсүүллээ."
ENROL_CHANGED = "Жагсаалтын байдал өөрчлөгдсөн тул хэнийг ч элсүүлсэнгүй. Шинэ байдлыг шалгаарай."
ENROL_GONE = "Энэ жагсаалт хүчингүй болсон. «Оюутан нэмэх»-ээс дахин эхлээрэй."
ENROL_TOO_MANY = "Нэг дор 500-аас олон код явуулах боломжгүй. Жагсаалтаа хувааж явуулаарай."
ENROL_NO_MANUAL = "Энэ хичээлд гараар элсүүлэх (manual enrolment) арга идэвхгүй байна. Сайтын админд хэлнэ үү."
