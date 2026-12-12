<?php

declare(strict_types=1);

namespace App\Admin\Presentation\Cli;

use App\Admin\Application\AdminPasswordPolicy;
use App\Admin\Application\CreateAdmin;
use App\Admin\Domain\Exception\AdminEmailAlreadyTaken;
use App\Admin\Domain\Model\AdminRole;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:admin:create', description: 'Creates an administration panel user. The password is asked interactively.')]
final class CreateAdminCommand extends Command
{
    public function __construct(
        private readonly CreateAdmin $createAdmin,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $roles = implode(', ', array_map(static fn (AdminRole $role): string => $role->value, AdminRole::cases()));

        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Admin email')
            ->addOption('role', null, InputOption::VALUE_REQUIRED, \sprintf('Admin role (%s)', $roles));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = $input->getArgument('email');
        $roleValue = $input->getOption('role');

        if (!\is_string($email) || !\is_string($roleValue)) {
            $io->error('Email argument and --role option are required.');

            return Command::INVALID;
        }

        $role = AdminRole::tryFrom($roleValue);

        if (null === $role) {
            $io->error(\sprintf('Unknown role "%s".', $roleValue));

            return Command::INVALID;
        }

        $emailViolations = $this->validator->validate($email, [new Assert\NotBlank(), new Assert\Email(), new Assert\Length(max: 180)]);

        if (\count($emailViolations) > 0) {
            $io->error(\sprintf('Invalid email: %s', $emailViolations->get(0)->getMessage()));

            return Command::INVALID;
        }

        $password = $io->askHidden('Password');

        if (!\is_string($password)) {
            $io->error('Password is required.');

            return Command::INVALID;
        }

        // Windows PowerShell prefixes piped input with a UTF-8 BOM; it must not become part of the password.
        if (str_starts_with($password, "\u{FEFF}")) {
            $password = substr($password, \strlen("\u{FEFF}"));
        }

        $passwordViolations = $this->validator->validate(
            $password,
            new Assert\Length(min: AdminPasswordPolicy::MIN_LENGTH, max: AdminPasswordPolicy::MAX_LENGTH),
        );

        if (\count($passwordViolations) > 0) {
            $io->error(\sprintf('Invalid password: %s', $passwordViolations->get(0)->getMessage()));

            return Command::INVALID;
        }

        try {
            $admin = $this->createAdmin->create($email, $password, $role);
        } catch (AdminEmailAlreadyTaken $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Admin #%d %s (%s) created.', $admin->id(), $admin->email(), $admin->role()->value));

        return Command::SUCCESS;
    }
}
