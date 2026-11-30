/**
 * Findkit public token: the project id optionally followed by a region, eg.
 * "p68GxRvaA" or "p68GxRvaA:eu-north-1".
 *
 * The region ends up in the hostname of the search endpoint so it must never
 * contain anything that could change the host, such as dots, slashes or
 * @-signs. Keep in sync with Utils::is_valid_public_token() in PHP.
 */
const PUBLIC_TOKEN_PATTERN = /^[A-Za-z0-9_-]+(:[a-z0-9-]+)?$/;

/**
 * Slug of a theme.json color preset
 */
const COLOR_SLUG_PATTERN = /^[A-Za-z0-9_-]+$/;

export function isValidPublicToken(token: unknown): token is string {
	return typeof token === "string" && PUBLIC_TOKEN_PATTERN.test(token);
}

export function isValidColorSlug(slug: unknown): slug is string {
	return typeof slug === "string" && COLOR_SLUG_PATTERN.test(slug);
}
