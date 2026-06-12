<?php
$config = [
    "digest_alg" => "sha512",
    "private_key_bits" => 4096,
    "private_key_type" => OPENSSL_KEYTYPE_RSA,
];
$res = openssl_pkey_new($config);
if (!$res) {
    die("Erro ao gerar chave: " . openssl_error_string());
}
openssl_pkey_export($res, $privKey);
$pubKey = openssl_pkey_get_details($res)['key'];

file_put_contents('C:/Users/Almoxarifado/.gemini/antigravity/brain/360c03b3-f779-49c5-97f1-51d9e37fd048/scratch/rsa_private.key', $privKey);
file_put_contents('C:/Users/Almoxarifado/.gemini/antigravity/brain/360c03b3-f779-49c5-97f1-51d9e37fd048/scratch/rsa_public.key', $pubKey);

echo "Chaves geradas com sucesso.\n";
