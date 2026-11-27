<?php

/*
 * PEAR Auth MDB2 container for GRASE admin accounts.
 *
 * Password storage:
 *   - New and changed passwords are hashed with bcrypt via password_hash()
 *     (cryptType "grasehash"). Hashes are exactly 60 characters, which fits
 *     the existing `auth.password varchar(60)` column.
 *   - Legacy "sha1salt" hashes (9-char salt + sha1, 49 chars) are still
 *     accepted, compared in constant time, and transparently upgraded to
 *     bcrypt on the next successful login.
 */
class Auth_Container_MDB2_Salt extends Auth_Container_MDB2
{
    /**
     * Set by verifyPassword() when a login matched a legacy hash, so that
     * fetchData() can re-hash the password with the current algorithm.
     * @var bool
     */
    private $needsRehash = false;

    function __construct($dsn)
    {
        parent::__construct($dsn);
    }

    /**
     * Authenticate, then upgrade legacy password hashes on success.
     */
    function fetchData($username, $password, $isChallengeResponse = false)
    {
        $this->needsRehash = false;
        $result = parent::fetchData($username, $password, $isChallengeResponse);

        if ($result === true && $this->needsRehash && !$isChallengeResponse) {
            $this->needsRehash = false;
            // Same trimming the parent applies before verification
            $rehash = $this->changePassword($username, trim($password, "\r\n"));
            if (PEAR::isError($rehash) || MDB2::isError($rehash)) {
                $this->log('Auth_Container_MDB2_Salt: password rehash failed', AUTH_LOG_ERR);
            } else {
                $this->log('Auth_Container_MDB2_Salt: upgraded legacy password hash', AUTH_LOG_INFO);
            }
        }

        return $result;
    }

    /**
     * Crypt and verify the entered password
     *
     * @param  string Entered password
     * @param  string Password from the data container (usually this password
     *                is already encrypted.
     * @param  string Type of algorithm with which the password from
     *                the container has been crypted.
     * @return bool   True, if the passwords match
     */
    public function verifyPassword($password1, $password2, $cryptType = "grasehash")
    {
        $this->log('Auth_Container::verifyPassword() called.', AUTH_LOG_DEBUG);
        $password1 = (string)$password1;
        $password2 = (string)$password2;

        switch ($cryptType) {
            case "grasehash":
            case "sha1salt":
                if (grase_is_modern_hash($password2)) {
                    if (!password_verify($password1, $password2)) {
                        return false;
                    }
                    if (password_needs_rehash($password2, PASSWORD_BCRYPT)) {
                        $this->needsRehash = true;
                    }
                    return true;
                }
                // Legacy sha1salt hash
                if (strlen($password2) === 49 && hash_equals($password2, sha1salt($password1, $password2))) {
                    $this->needsRehash = true;
                    return true;
                }
                return false;
            case "none":
            case "":
                return hash_equals($password2, $password1);
            default:
                // Unsupported or weak algorithms (md5, crypt, arbitrary
                // functions) are deliberately not accepted.
                return false;
        }
    }

    function sha1salt($plainText, $salt = null)
    {
        return sha1salt($plainText, $salt);
    }
}

/**
 * True if $hash was produced by password_hash() (bcrypt/argon2).
 */
function grase_is_modern_hash($hash)
{
    $info = password_get_info((string)$hash);
    return !empty($info['algo']);
}

/*
 * Hash function used by the PEAR Auth MDB2 container when adding users and
 * changing passwords. The container calls the function named by the
 * "cryptType" option, so it must be a global function.
 */
function grasehash($plainText)
{
    return password_hash((string)$plainText, PASSWORD_BCRYPT);
}

/*
 * LEGACY: salted SHA-1 hash, kept only so existing hashes can be verified
 * and upgraded. Do not use for new passwords.
 *
 * Due to a bug in the MDB2 Container, this function needs to be global.
 */
function sha1salt($plainText, $salt = null)
{
    $SALT_LENGTH = 9;
    if ($salt === null) {
        $salt = substr(bin2hex(random_bytes(8)), 0, $SALT_LENGTH);
    } else {
        $salt = substr($salt, 0, $SALT_LENGTH);
    }

    return $salt . sha1($salt . $plainText);
}
