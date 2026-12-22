export type User = {
    id: number;
    name: string;
    email: string;
    role: string;
};

export type Auth = {
    user: User;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
