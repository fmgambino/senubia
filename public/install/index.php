<?php
require __DIR__ . "/../../app/bootstrap.php";
if (
    file_exists(ROOT . "/storage/installed.lock") ||
    file_exists(ROOT . "/storage/config.php")
) {
    http_response_code(403);
    exit(
        "Instalador bloqueado. Ingresá a SENUBIA. Si hubo una instalación incompleta, consultá la guía de recuperación."
    );
}
$requirements = [
    "PHP 8.2 o superior" => PHP_VERSION_ID >= 80200,
    "PDO MySQL" => extension_loaded("pdo_mysql"),
    "OpenSSL" => extension_loaded("openssl"),
    "cURL" => extension_loaded("curl"),
    "ZIP (actualizaciones)" => extension_loaded("zip"),
    "Fileinfo" => extension_loaded("fileinfo"),
    "Sesiones" => extension_loaded("session"),
    "Carpeta storage escribible" => is_writable(ROOT . "/storage"),
    "Archivos privados escribibles" => is_writable(ROOT . "/storage/private"),
];
$_SESSION["setup_csrf"] ??= bin2hex(random_bytes(24));
$error = "";
$done = false;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        if (in_array(false, $requirements, true)) {
            throw new RuntimeException(
                "El servidor debe cumplir todos los requisitos.",
            );
        }
        if (!hash_equals($_SESSION["setup_csrf"], $_POST["csrf"] ?? "")) {
            throw new RuntimeException("Recargá el instalador.");
        }
        $key = trim(file_get_contents(ROOT . "/storage/setup.key"));
        if (!hash_equals($key, trim($_POST["setup_key"] ?? ""))) {
            throw new RuntimeException("Clave de instalación incorrecta.");
        }
        $lock = fopen(ROOT . "/storage/install.mutex", "c");
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException("Ya hay una instalación en curso.");
        }
        if (
            file_exists(ROOT . "/storage/config.php") ||
            file_exists(ROOT . "/storage/installed.lock")
        ) {
            throw new RuntimeException("La instalación ya está bloqueada.");
        }
        $c = [];
        foreach (
            [
                "db_host",
                "db_port",
                "db_name",
                "db_user",
                "db_password",
                "base_url",
            ]
            as $f
        ) {
            $c[$f] = $f === "db_password" ? (string) ($_POST[$f] ?? "") : trim($_POST[$f] ?? "");
        }
        if (
            !preg_match('/^[a-zA-Z0-9_.:-]+$/', $c["db_host"]) ||
            !ctype_digit($c["db_port"]) ||
            !preg_match('/^[a-zA-Z0-9_]+$/', $c["db_name"])
        ) {
            throw new RuntimeException("Configuración de MySQL inválida.");
        }
        $c["base_url"] = rtrim($c["base_url"], "/");
        $url = parse_url($c["base_url"]);
        if (
            !filter_var($c["base_url"], FILTER_VALIDATE_URL) ||
            ($url["scheme"] !== "https" &&
                !in_array($url["host"], ["localhost", "127.0.0.1"], true)) ||
            isset($url["query"]) ||
            isset($url["fragment"]) ||
            isset($url["user"])
        ) {
            throw new RuntimeException(
                "Usá la URL HTTPS definitiva sin barra final ni parámetros.",
            );
        }
        $email = strtolower(trim($_POST["email"] ?? ""));
        $name = trim($_POST["name"] ?? "");
        $pw = $_POST["password"] ?? "";
        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            !$name ||
            strlen($pw) < 12
        ) {
            throw new RuntimeException(
                "Completá el SuperAdmin y una contraseña de al menos 12 caracteres.",
            );
        }
        $pdo = new PDO(
            "mysql:host=" .
                $c["db_host"] .
                ";port=" .
                $c["db_port"] .
                ";dbname=" .
                $c["db_name"] .
                ";charset=utf8mb4",
            $c["db_user"],
            $c["db_password"],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        if ($pdo->query("SHOW TABLES")->fetch()) {
            throw new RuntimeException(
                "Usá una base de datos vacía y exclusiva para SENUBIA.",
            );
        }
        foreach (
            explode(";", file_get_contents(ROOT . "/database/schema.sql"))
            as $statement
        ) {
            if (trim($statement) !== "") {
                $pdo->exec($statement);
            }
        }
        $pdo->beginTransaction();
        $s = $pdo->prepare(
            "INSERT INTO users(name,email,password_hash,superadmin) VALUES(?,?,?,1)",
        );
        $s->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT)]);
        $s = $pdo->prepare(
            "INSERT INTO plans(name,max_students,price,months,enabled) VALUES(?,?,0,1,0)",
        );
        foreach (
            [
                ["Standar", 150],
                ["Plan 300", 300],
                ["Plan 500", 500],
                ["Plan 750", 750],
                ["Plan +1000", null],
            ]
            as $p
        ) {
            $s->execute($p);
        }
        $pdo->commit();
        $c["key"] = base64_encode(random_bytes(32));
        $text = "<?php\nreturn " . var_export($c, true) . ";\n";
        if (
            file_put_contents(
                ROOT . "/storage/config.php.tmp",
                $text,
                LOCK_EX,
            ) === false ||
            !rename(
                ROOT . "/storage/config.php.tmp",
                ROOT . "/storage/config.php",
            )
        ) {
            throw new RuntimeException("No se pudo guardar la configuración.");
        }
        chmod(ROOT . "/storage/config.php", 0600);
        file_put_contents(
            ROOT . "/storage/installed.lock",
            date(DATE_ATOM),
            LOCK_EX,
        );
        unlink(ROOT . "/storage/setup.key");
        flock($lock, LOCK_UN);
        fclose($lock);
        $done = true;
    } catch (Throwable $e) {
        error_log("SENUBIA install: " . $e->getMessage());
        $error =
            $e instanceof PDOException
                ? "No se pudo conectar o inicializar MySQL. Revisá los datos y el registro del servidor."
                : $e->getMessage();
    }
}
function h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES, "UTF-8");
}
?><!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalador SENUBIA</title><link rel="stylesheet" href="../assets/sitra.css"><link rel="stylesheet" href="../assets/senubia.css"></head><body><main class="installer"><div class="brand"><img src="../icon.svg" alt="SENUBIA"><h1>Instalación de SENUBIA</h1></div><p>PWA SaaS · PHP + MySQL · Versión piloto 0.1.2</p>
<?php if (
    $done
): ?><section class="panel"><h2>Instalación completada</h2><p>El instalador quedó bloqueado. Conservá una copia privada de la configuración y retiralo del servidor.</p><a class="primary button" href="../">Ingresar a SENUBIA</a><ol><li>Creá una institución.</li><li>Configurá precios y publicá tus planes.</li><li>Asigná una suscripción y creá al administrador institucional.</li><li>Configurá tus cuentas bancarias y Mercado Pago.</li></ol></section>
<?php else: ?>
<section class="panel"><h2>1. Comprobación del servidor</h2><?php foreach (
    $requirements
    as $label => $ok
): ?><p><?= $ok ? "✓" : "✗" ?> <?= h(
     $label,
 ) ?></p><?php endforeach; ?></section>
<?php if ($error): ?><p class="notice" role="alert"><?= h(
    $error,
) ?></p><?php endif; ?>
<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?= h(
    $_SESSION["setup_csrf"],
) ?>"><section class="panel"><h2>2. Autorización de instalación</h2><p>Copiá la clave del archivo privado <strong>storage/setup.key</strong> incluido en el paquete. No la compartas.</p><label class="field">Clave de instalación<input name="setup_key" type="password" required></label></section><section class="panel"><h2>3. Base de datos MySQL</h2><p>Creá una base vacía en MySQL. En XAMPP podés usar root y dejar la contraseña vacía si no configuraste una. En Hostinger copiá las credenciales de hPanel.</p><?php foreach (
    [
        "db_host" => ["Servidor", "localhost"],
        "db_port" => ["Puerto", "3306"],
        "db_name" => ["Base de datos", ""],
        "db_user" => ["Usuario", ""],
        "db_password" => ["Contraseña", ""],
    ]
    as $key => $v
): ?><label class="field"><?= h($v[0]) ?><input name="<?= h(
    $key,
) ?>" type="<?= $key === "db_password" ? "password" : "text" ?>" value="<?= h(
    $v[1],
) ?>"<?= $key === "db_password" ? "" : " required" ?>></label><?php endforeach; ?></section><section class="panel"><h2>4. Plataforma y SuperAdmin</h2><label class="field">URL definitiva de SENUBIA<input name="base_url" placeholder="https://senubia.tudominio.com" required></label><label class="field">Tu nombre<input name="name" required></label><label class="field">Correo SuperAdmin<input type="email" name="email" required></label><label class="field">Contraseña — mínimo 12 caracteres<input type="password" name="password" minlength="12" required></label><p>Se crearán los cinco planes con precios pendientes y sin publicar. No se crean datos escolares de ejemplo.</p><button class="primary" <?= in_array(
    false,
    $requirements,
    true,
)
    ? "disabled"
    : "" ?>>5. Instalar SENUBIA</button></section></form><?php endif; ?><footer class="footer">SENUBIA Una innovación de <a href="https://electronicagambino.com/" target="_blank" rel="noopener noreferrer">Electrónica Gambino</a></footer></main></body></html>
