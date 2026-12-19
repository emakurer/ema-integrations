MODULE := emakurer
ROOT := $(abspath $(dir $(lastword $(MAKEFILE_LIST))))
DIST := $(ROOT)/dist
ZIP := $(ROOT)/$(MODULE).zip

.PHONY: test lint package clean

test:
	php $(ROOT)/tests/run.php

lint:
	find $(ROOT) -name '*.php' -print0 | xargs -0 -n1 php -l

package: clean
	mkdir -p $(DIST)/$(MODULE)
	cp -a $(ROOT)/emakurer.php $(ROOT)/config.xml $(ROOT)/index.php $(ROOT)/logo.png $(ROOT)/LICENSE $(ROOT)/README.md $(DIST)/$(MODULE)/
	cp -a $(ROOT)/classes $(ROOT)/sql $(ROOT)/views $(ROOT)/mails $(ROOT)/translations $(DIST)/$(MODULE)/
	find $(DIST)/$(MODULE) -name '.DS_Store' -delete
	cd $(DIST) && zip -r $(ZIP) $(MODULE) -x '*/tests/*' '*/Makefile' '*/dist/*'
	rm -rf $(DIST)
	@echo "Wrote $(ZIP)"

clean:
	rm -rf $(DIST) $(ZIP)
