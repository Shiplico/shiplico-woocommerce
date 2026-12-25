.PHONY: zip

# Builds the archive that WordPress imports, from the last commit.
zip:
	git archive --prefix=shiplico-woocommerce/ --output=shiplico-woocommerce.zip HEAD
