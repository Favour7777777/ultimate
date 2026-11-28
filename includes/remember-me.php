<?php

function clearRememberMeCookie(): void
{
    setcookie(
        "ultimate_session",
        "",
        [
            "expires" => time() - 3600,
            "path" => "/",
            "secure" => isset($_SERVER["HTTPS"]) &&
                $_SERVER["HTTPS"] !== "off",
            "httponly" => true,
            "samesite" => "Lax"
        ]
    );

    unset($_COOKIE["ultimate_session"]);
}

function forgetRememberedSession(mysqli $conn): void
{
    if(
        isset($_COOKIE["ultimate_session"]) &&
        is_string($_COOKIE["ultimate_session"]) &&
        preg_match('/^[a-f0-9]{64}$/i', $_COOKIE["ultimate_session"])
    ){
        $tokenHash = hash("sha256", $_COOKIE["ultimate_session"]);
        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM user_sessions WHERE token_hash = ?"
        );

        if(!$stmt){
            throw new RuntimeException(
                "Could not remove the remembered sign-in."
            );
        }

        mysqli_stmt_bind_param($stmt, "s", $tokenHash);

        if(!mysqli_stmt_execute($stmt)){
            mysqli_stmt_close($stmt);
            throw new RuntimeException(
                "Could not remove the remembered sign-in."
            );
        }

        mysqli_stmt_close($stmt);
    }

    clearRememberMeCookie();
}

function restoreRememberedUser(mysqli $conn): bool
{
    if(
        isset($_SESSION["user_id"]) ||
        !isset($_COOKIE["ultimate_session"])
    ){
        return false;
    }

    $persistentToken = $_COOKIE["ultimate_session"];

    if(
        !is_string($persistentToken) ||
        !preg_match('/^[a-f0-9]{64}$/i', $persistentToken)
    ){
        clearRememberMeCookie();
        return false;
    }

    $tokenHash = hash("sha256", $persistentToken);
    $query = "
        SELECT
            user_sessions.id AS session_id,
            users.id,
            users.fullname,
            users.email,
            users.status
        FROM user_sessions
        INNER JOIN users
            ON users.id = user_sessions.user_id
        WHERE user_sessions.token_hash = ?
        AND user_sessions.expires_at > NOW()
        LIMIT 1
    ";
    $stmt = mysqli_prepare($conn, $query);

    if(!$stmt){
        throw new RuntimeException(
            "Could not check the remembered sign-in."
        );
    }

    mysqli_stmt_bind_param($stmt, "s", $tokenHash);

    if(!mysqli_stmt_execute($stmt)){
        mysqli_stmt_close($stmt);
        throw new RuntimeException(
            "Could not check the remembered sign-in."
        );
    }

    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if(!$user){
        forgetRememberedSession($conn);
        return false;
    }

    if($user["status"] !== "Active"){
        $deleteStmt = mysqli_prepare(
            $conn,
            "DELETE FROM user_sessions WHERE id = ?"
        );

        if(!$deleteStmt){
            throw new RuntimeException(
                "Could not remove an inactive remembered sign-in."
            );
        }

        mysqli_stmt_bind_param($deleteStmt, "i", $user["session_id"]);

        if(!mysqli_stmt_execute($deleteStmt)){
            mysqli_stmt_close($deleteStmt);
            throw new RuntimeException(
                "Could not remove an inactive remembered sign-in."
            );
        }

        mysqli_stmt_close($deleteStmt);
        clearRememberMeCookie();
        return false;
    }

    session_regenerate_id(true);
    $_SESSION["user_id"] = $user["id"];
    $_SESSION["user_name"] = $user["fullname"];
    $_SESSION["user_email"] = $user["email"];

    $updateStmt = mysqli_prepare(
        $conn,
        "UPDATE user_sessions SET last_used_at = NOW() WHERE id = ?"
    );

    if(!$updateStmt){
        throw new RuntimeException(
            "Could not update the remembered sign-in."
        );
    }

    mysqli_stmt_bind_param($updateStmt, "i", $user["session_id"]);

    if(!mysqli_stmt_execute($updateStmt)){
        mysqli_stmt_close($updateStmt);
        throw new RuntimeException(
            "Could not update the remembered sign-in."
        );
    }

    mysqli_stmt_close($updateStmt);
    return true;
}

