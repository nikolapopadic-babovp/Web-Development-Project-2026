<?php
class UserService extends BaseService
{
    // Reject removal if the locked list contains only the target administrator.
    private function protectLastAdmin(int $id): void
    {
        if ($this->dao->lockAdminIds() === [$id]) {
            throw new ServiceException('Keep at least one admin. Promote a second account first.', 409);
        }
    }

    // Serialize demotions because two administrators could otherwise demote each other simultaneously.
    public function update(int $id, array $data): array
    {
        if (($data['role'] ?? null) !== 'player') return parent::update($id, $data);
        return $this->dao->transaction(function () use ($id, $data): array {
            $this->protectLastAdmin($id);
            return parent::update($id, $data);
        });
    }

    // Check the last-admin invariant and delete within the same transaction.
    public function delete(int $id): void
    {
        $this->dao->transaction(function () use ($id): void {
            $this->protectLastAdmin($id);
            parent::delete($id);
        });
    }

    // Use injected dependencies in tests or construct the default DAOs for UserService.
    public function __construct(?UserDao $dao = null)
    {
        parent::__construct($dao ?? new UserDao());
    }

    // Verify the submitted password against its stored hash and remove the hash before returning user data.
    public function login(array $input): array
    {
        $email = Validation::email($input['email']);
        $password = $input['password'];
        $user = $this->dao->getByEmailWithHash($email);
        // Return the same failure for an unknown account or bad password.
        if (!$user || !is_string($password) || strlen($password) > 72 || str_contains($password, "\0")
            || !password_verify($password, $user['password_hash'])) {
            throw new ServiceException('Incorrect email or password.', 401);
        }
        // Remove the hash at the service boundary before the response can be serialized.
        unset($user['password_hash']);
        return $user;
    }

    // Convert accepted input to writable fields. Updates may omit fields that creation requires.
    protected function validate(array $data, bool $creating): array
    {
        Validation::fields($data, ['full_name', 'email', 'password', 'role'], $creating ? ['full_name', 'email', 'password'] : []);
        $clean = [];
        if (array_key_exists('full_name', $data)) {
            $clean['full_name'] = Validation::text($data['full_name'], 'full_name', 100);
            if (Validation::length($clean['full_name']) < 2) {
                throw new ServiceException('Full name must have at least two characters.');
            }
        }
        if (array_key_exists('email', $data)) $clean['email'] = Validation::email($data['email']);
        if (array_key_exists('password', $data)) {
            // Store the salted bcrypt result. Future logins verify it without decrypting anything.
            $clean['password_hash'] = password_hash(Validation::password($data['password']), PASSWORD_BCRYPT);
        }
        if (array_key_exists('role', $data)) $clean['role'] = Validation::oneOf($data['role'], 'role', ['admin', 'player']);
        // Public registration reaches this default because its route rejects role input.
        if ($creating && !isset($clean['role'])) $clean['role'] = 'player';
        return $clean;
    }

    // Check business constraints before insertion. The base class provides an optional hook.
    protected function beforeCreate(array $data): void
    {
        if ($this->dao->emailExists($data['email'])) {
            throw new ServiceException('Email address is already registered.', 409);
        }
    }

    // Use stored values alongside partial input to validate the effective change.
    protected function beforeUpdate(int $id, array $data, array $existing): void
    {
        if (isset($data['email']) && $data['email'] !== $existing['email'] && $this->dao->emailExists($data['email'])) {
            throw new ServiceException('Email address is already registered.', 409);
        }
    }
}
