<?php

/**
 * Calculates the hash for a given block's data.
 *
 * @param int $block_id
 * @param string $timestamp
 * @param string $transactions_json
 * @param string $previous_hash
 * @return string
 */
function calculate_hash(int $block_id, string $timestamp, string $transactions_json, string $previous_hash): string {
    $data_to_hash = (string)$block_id . $timestamp . $transactions_json . $previous_hash;
    return hash('sha256', $data_to_hash);
}

/**
 * Fetches the latest block from the database.
 *
 * @param mysqli $connect
 * @return array|null
 */
function get_latest_block(mysqli $connect): ?array {
    $result = mysqli_query($connect, "SELECT * FROM vote_blocks ORDER BY block_id DESC LIMIT 1");
    if ($result && mysqli_num_rows($result) > 0) {
        return mysqli_fetch_assoc($result);
    }
    return null;
}

/**
 * Creates the very first block in the chain (Genesis Block).
 * This should only be run once when initializing the system.
 *
 * @param mysqli $connect
 * @return bool
 */
function create_genesis_block(mysqli $connect): bool {
    $latest_block = get_latest_block($connect);
    if ($latest_block !== null) {
        return true; // Genesis block already exists
    }

    $block_id = 1;
    $timestamp = date('Y-m-d H:i:s'); // Format compatible with standard SQL DATETIME
    $transactions = json_encode(['genesis_block' => true]);
    $previous_hash = '0'; // Genesis block has no predecessor
    $current_hash = calculate_hash($block_id, $timestamp, $transactions, $previous_hash);

    $stmt = mysqli_prepare($connect, "INSERT INTO vote_blocks (block_id, timestamp, transactions, previous_hash, current_hash) VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "issss", $block_id, $timestamp, $transactions, $previous_hash, $current_hash);
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $success;
}

/**
 * Adds a new block containing one or more vote transactions to the blockchain.
 *
 * @param mysqli $connect
 * @param array $transactions_data An array of vote transaction data arrays.
 * @return bool
 */
function add_block(mysqli $connect, array $transactions_data): bool {
    $latest_block = get_latest_block($connect);
    if ($latest_block === null) {
        // Attempt to create Genesis block if it doesn't exist
        if (!create_genesis_block($connect)) {
            error_log("Blockchain Error: Failed to create Genesis Block.");
            return false;
        }
        $latest_block = get_latest_block($connect);
    }

    $new_block_id = (int)$latest_block['block_id'] + 1; // Explicitly cast to int before incrementing
    $timestamp = date('Y-m-d H:i:s'); // Format compatible with standard SQL DATETIME
    // Use flags to ensure consistent JSON formatting, especially for numbers.
    $transactions = json_encode($transactions_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_NUMERIC_CHECK);
    $previous_hash = $latest_block['current_hash'];
    $current_hash = calculate_hash($new_block_id, $timestamp, $transactions, $previous_hash); // $new_block_id is already an int

    $stmt = mysqli_prepare($connect, "INSERT INTO vote_blocks (block_id, timestamp, transactions, previous_hash, current_hash) VALUES (?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "issss", $new_block_id, $timestamp, $transactions, $previous_hash, $current_hash);
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $success;
}

/**
 * Validates the integrity of the entire blockchain.
 *
 * @param mysqli $connect
 * @return true|string True if the chain is valid, or a string with an error message if it's invalid.
 */
function is_chain_valid(mysqli $connect) {
    $result = mysqli_query($connect, "SELECT * FROM vote_blocks ORDER BY block_id ASC");
    $blocks = mysqli_fetch_all($result, MYSQLI_ASSOC);

    if (empty($blocks)) {
        return true; // An empty chain is technically valid.
    }

    // 1. Validate the Genesis Block (the first block)
    $genesis_block = $blocks[0];
    if ($genesis_block['block_id'] != 1) {
        return "Chain Invalid: Genesis block ID is not 1.";
    }
    if ($genesis_block['previous_hash'] !== '0') {
        return "Chain Invalid: Genesis block's previous_hash is not '0'.";
    }
    // Re-encode transactions to ensure canonical form for hashing
    $genesis_transactions_canonical = json_encode(json_decode($genesis_block['transactions']));
    $recalculated_genesis_hash = calculate_hash((int)$genesis_block['block_id'], $genesis_block['timestamp'], $genesis_transactions_canonical, $genesis_block['previous_hash']);

    if ($genesis_block['current_hash'] !== $recalculated_genesis_hash) {
        return "Chain Invalid: Genesis block (ID #1) has been tampered with. Stored hash does not match calculated hash.";
    }

    // 2. Validate the rest of the chain
    for ($i = 1; $i < count($blocks); $i++) {
        $current_block = $blocks[$i];
        $previous_block = $blocks[$i - 1];

        // 2a. Check if the block IDs are sequential. This detects deleted blocks.
        if ((int)$current_block['block_id'] !== (int)$previous_block['block_id'] + 1) {
            return "Chain Invalid: A block is missing. Expected block ID " . ((int)$previous_block['block_id'] + 1) . " but found " . $current_block['block_id'] . ".";
        }

        // 2b. Check if the current block's hash is still valid (detects tampering within the block)
        $decoded_transactions = json_decode($current_block['transactions'], true);
        $transactions_canonical = json_encode($decoded_transactions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_NUMERIC_CHECK);
        $recalculated_hash = calculate_hash((int)$current_block['block_id'], $current_block['timestamp'], $transactions_canonical, $current_block['previous_hash']);

        if ($current_block['current_hash'] !== $recalculated_hash) {
            return "Chain Invalid: Data tampering detected in block #" . $current_block['block_id'] . ". Stored hash does not match calculated hash.";
        }

        // 2c. Check if the block is correctly linked to the previous block's hash
        if ($current_block['previous_hash'] !== $previous_block['current_hash']) {
            return "Chain Invalid: Chain link is broken between block #" . $previous_block['block_id'] . " and #" . $current_block['block_id'] . ". Hashes do not match.";
        }
    }
    return true;
}

/**
 * Securely calculates final vote results by reading the entire valid blockchain.
 * Returns null if the chain is invalid.
 *
 * @param mysqli $connect
 * @return array|null
 */
function get_results_from_blockchain(mysqli $connect): ?array {
    // 1. First, ensure the blockchain is valid.
    $chain_validity = is_chain_valid($connect);
    if ($chain_validity !== true) {
        error_log("Attempted to calculate results from an INVALID blockchain. Reason: " . $chain_validity);
        return null; // Return null to indicate a compromised chain.
    }

    // 2. If valid, fetch all blocks to tally votes.
    $result = mysqli_query($connect, "SELECT transactions FROM vote_blocks ORDER BY block_id ASC");
    $blocks_transactions = mysqli_fetch_all($result, MYSQLI_ASSOC);

    $final_results = [];

    foreach ($blocks_transactions as $block_trans) {
        $transactions = json_decode($block_trans['transactions'], true);

        // Skip the genesis block which has no vote data
        if (isset($transactions['genesis_block'])) {
            continue;
        }

        // Tally votes from the transactions in the current block
        foreach ($transactions as $vote) {
            $candidate_id = $vote['candidate_id'];
            $final_results[$candidate_id] = ($final_results[$candidate_id] ?? 0) + 1; // Each entry is one vote
        }
    }

    return $final_results;
}

/**
 * Retrieves the current status of the election ('running' or 'stopped').
 *
 * @param mysqli $connect
 * @return string
 */
function get_election_status(mysqli $connect): string {
    $query = "SELECT setting_value FROM election_settings WHERE setting_key = 'election_status' LIMIT 1";
    $result = mysqli_query($connect, $query);
    if ($result && mysqli_num_rows($result) > 0) {
        $row = mysqli_fetch_assoc($result);
        return $row['setting_value'];
    }
    // Default to 'stopped' if the setting is not found for security.
    return 'stopped';
}
?>