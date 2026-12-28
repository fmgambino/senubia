<?php
require __DIR__ . "/../app/errors.php";
require __DIR__ . "/../app/bootstrap.php";
if (!file_exists(ROOT . "/storage/installed.lock")) {
    fail("Instalación pendiente.", 503);
}
require ROOT . "/app/extension.php";
$action="file";$method=$_SERVER["REQUEST_METHOD"];
require ROOT . "/app/auth_extra.php";
extension_schema();
user();
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    csrf();
    $purpose = $_POST["purpose"] ?? "material";
    if (
        !in_array(
            $purpose,
            ["logo", "material", "proof", "payslip", "submission", "review", "profile", "chat"],
            true,
        )
    ) {
        fail("Tipo de adjunto inválido.");
    }
    $tenant =
        in_array($purpose,["logo","profile"],true) && (($_POST["scope"] ?? "") === "platform" || empty($_SESSION["tenant_id"]))
            ? 0
            : tid();
    if ($tenant === 0) {
        super();
    }
    if ($purpose === "logo" && $tenant) {
        permit(["admin", "accountant"]);
    }
    if ($purpose === "payslip") {
        permit(["admin", "hr", "accountant"]);
    }
    if ($purpose === "material") {
        permit(["admin", "teacher", "director", "secretary"]);
    }
    if (in_array($purpose, ["material", "payslip", "submission"], true)) {
        writable();
    }
    $f = $_FILES["file"] ?? null;
    if (
        !$f ||
        $f["error"] !== UPLOAD_ERR_OK ||
        $f["size"] > 10 * 1024 * 1024 ||
        $f["size"] <= 0
    ) {
        fail("Adjuntá un archivo de hasta 10 MB.");
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f["tmp_name"]);
    $types = [
        "application/pdf" => "pdf",
        "image/png" => "png",
        "image/jpeg" => "jpg",
        "image/webp" => "webp",
        "text/plain" => "txt",
        "application/zip" => "zip",
        "application/vnd.openxmlformats-officedocument.wordprocessingml.document" => "docx",
        "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" => "xlsx",
    ];
    if (!isset($types[$mime])) {
        fail("Formatos permitidos: PDF, PNG, JPG, WEBP y TXT.");
    }
    if (in_array($purpose,["logo","profile"],true) && !str_starts_with($mime, "image/")) {
        fail("El logo debe ser una imagen PNG, JPG o WEBP.");
    }
    if ($purpose === "payslip" && $mime !== "application/pdf") {
        fail("El recibo debe ser PDF.");
    }
    $name = bin2hex(random_bytes(24)) . "." . $types[$mime];
    if (
        !move_uploaded_file($f["tmp_name"], ROOT . "/storage/private/" . $name)
    ) {
        fail("No se pudo guardar el archivo.");
    }
    chmod(ROOT . "/storage/private/" . $name, 0600);
    $original = substr(
        preg_replace("/[^\pL\pN ._()-]/u", "_", basename($f["name"])),
        0,
        180,
    );
    sql(
        "INSERT INTO files(tenant_id,user_id,purpose,original_name,disk_name,mime,size_bytes) VALUES(?,?,?,?,?,?,?)",
        [$tenant, user()["id"], $purpose, $original, $name, $mime, $f["size"]],
    );
    $id = (int) db()->lastInsertId();
    audit("file.uploaded", ["id" => $id, "purpose" => $purpose], $tenant);
    reply(["id" => $id, "name" => $original]);
}
$f = sql("SELECT * FROM files WHERE id=?", [(int) ($_GET["id"] ?? 0)])->fetch();
if (!$f) {
    fail("Archivo no encontrado.", 404);
}
$allowed =
    (bool) user()["superadmin"] || (int) $f["user_id"] === (int) user()["id"];
if (!$allowed) {
    $t = tid();
    if($f['purpose']==='profile'&&(int)$f['tenant_id']===$t)$allowed=true;
    if($f['purpose']==='logo'&&in_array((int)$f['tenant_id'],[0,$t],true))$allowed=true;
    if(!$allowed&&sql('SELECT 1 FROM snb_messages x JOIN snb_threads t ON t.id=x.thread_id JOIN snb_chat_members m ON m.thread_id=t.id WHERE x.file_id=? AND t.tenant_id=? AND m.user_id=?',[$f['id'],$t,user()['id']])->fetch())$allowed=true;
    if ((int) $f["tenant_id"] === $t) {
        foreach (
            sql("SELECT * FROM resources WHERE tenant_id=?", [$t])->fetchAll()
            as $r
        ) {
            $r["data"] = json_decode($r["data"], true);
            $ids = [(int) ($r["data"]["file_id"] ?? 0)];
            foreach ($r["data"]["history"] ?? [] as $h) {
                $ids[] = (int) ($h["file_id"] ?? 0);
            }
            if (in_array((int) $f["id"], $ids, true) && can_read($r)) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            $p = sql(
                "SELECT * FROM payments WHERE proof_file_id=? AND tenant_id=?",
                [$f["id"], $t],
            )->fetch();
            $allowed =
                $p &&
                ((int) $p["payer_user_id"] === (int) user()["id"] ||
                    ((int) $p["owner_id"] === $t &&
                        has(["admin", "accountant"])));
        }
    }
    if (!$allowed && $f["purpose"] === "logo") {
        $allowed = (bool) sql(
            "SELECT id FROM bank_accounts WHERE logo_file_id=? AND active=1 AND owner_id IN (0,?)",
            [$f["id"], $t],
        )->fetch();
    }
}
if (!$allowed) {
    fail("Sin acceso al archivo.", 403);
}
$path = ROOT . "/storage/private/" . $f["disk_name"];
if (!is_file($path)) {
    fail("Archivo no disponible.", 404);
}
header("Content-Type: " . $f["mime"]);
$inline = str_starts_with($f["mime"], "image/") && in_array($f["purpose"],["logo","profile"],true);
header(
    "Content-Disposition: " .
        ($inline ? "inline" : "attachment") .
        '; filename="' .
        preg_replace("/[^a-zA-Z0-9._-]/", "_", $f["original_name"]) .
        '"',
);
header("Content-Length: " . $f["size_bytes"]);
header("Cache-Control: private, no-store");
readfile($path);
