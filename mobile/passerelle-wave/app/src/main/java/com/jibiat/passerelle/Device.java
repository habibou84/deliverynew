package com.jibiat.passerelle;

import android.security.keystore.KeyGenParameterSpec;
import android.security.keystore.KeyProperties;
import android.util.Base64;

import java.nio.charset.StandardCharsets;
import java.security.KeyPairGenerator;
import java.security.KeyStore;
import java.security.PrivateKey;
import java.security.Signature;
import java.security.cert.Certificate;
import java.security.spec.ECGenParameterSpec;

/**
 * Clé de ce téléphone : créée à la liaison dans le coffre d'Android (Android Keystore), elle ne peut pas en sortir, pas
 * même avec le téléphone branché à un ordinateur. Chaque envoi au serveur est signé avec elle : le code de liaison
 * recopié ailleurs ne sert à rien sans ce téléphone.
 */
final class Device {

    private static final String STORE = "AndroidKeyStore";
    private static final String ALIAS = "passerelle";

    private Device() {
    }

    /** Nouveau code de liaison : nouvelle clé */
    static synchronized void reset() {
        try {
            KeyStore store = KeyStore.getInstance(STORE);
            store.load(null);
            store.deleteEntry(ALIAS);
        } catch (Exception ignored) {
        }
    }

    /** Clé publique (X.509, base64) envoyée au serveur, qui retient la première reçue avec le code de liaison */
    static synchronized String publicKey() throws Exception {
        KeyStore store = KeyStore.getInstance(STORE);
        store.load(null);
        Certificate certificate = store.getCertificate(ALIAS);
        if (certificate == null) {
            KeyPairGenerator generator = KeyPairGenerator.getInstance(KeyProperties.KEY_ALGORITHM_EC, STORE);
            generator.initialize(new KeyGenParameterSpec.Builder(ALIAS, KeyProperties.PURPOSE_SIGN)
                    .setAlgorithmParameterSpec(new ECGenParameterSpec("secp256r1"))
                    .setDigests(KeyProperties.DIGEST_SHA256)
                    .build());
            generator.generateKeyPair();
            certificate = store.getCertificate(ALIAS);
        }
        return Base64.encodeToString(certificate.getPublicKey().getEncoded(), Base64.NO_WRAP);
    }

    /** Signature (ECDSA, SHA-256, base64) de l'heure et du contenu d'un envoi */
    static synchronized String sign(String time, byte[] body) throws Exception {
        KeyStore store = KeyStore.getInstance(STORE);
        store.load(null);
        PrivateKey key = (PrivateKey) store.getKey(ALIAS, null);
        if (key == null) {
            throw new IllegalStateException("clé du téléphone absente : collez de nouveau le code de liaison");
        }
        Signature signature = Signature.getInstance("SHA256withECDSA");
        signature.initSign(key);
        signature.update((time + "\n").getBytes(StandardCharsets.UTF_8));
        signature.update(body);
        return Base64.encodeToString(signature.sign(), Base64.NO_WRAP);
    }
}
